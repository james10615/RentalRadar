<?php
require_once 'helpers.php';
require_login();

$receipt_id = (int) ($_GET['id'] ?? 0);
if ($receipt_id <= 0) {
    die("Invalid receipt ID.");
}

$receipt = db_one(
    "SELECT r.*, u.first_name, u.surname, u.id_number as tenant_id, u.phone_no as tenant_phone,
            pr.property_name, pr.unit_name, pr.address AS property_address
     FROM receipts r
     JOIN users u ON r.tenant_id = u.id_number
     LEFT JOIN properties pr ON pr.id = r.property_id
     WHERE r.id = ?",
    'i',
    [$receipt_id]
);

if (!$receipt) {
    die("Receipt not found.");
}

if (current_role() !== 'admin' && $receipt['tenant_id'] !== current_user_id()) {
    die("Unauthorized: You do not have permission to view this receipt.");
}

if (current_role() !== 'admin' && is_null($receipt['received_by'])) {
    die("This payment is currently pending admin approval. You can download the receipt once it is confirmed.");
}

$breakdowns = db_all(
    "SELECT payment_due_date, amount_paid, tax_amount 
     FROM payments 
     WHERE receipt_id = ? 
     ORDER BY payment_due_date ASC",
    'i',
    [$receipt_id]
);

$receiver = db_one("SELECT CONCAT(first_name, ' ', surname) as name FROM users WHERE id_number = ?", 's', [$receipt['received_by']]);
$receivedBy = $receiver ? $receiver['name'] : 'System Admin';

if (($_GET['format'] ?? '') === 'pdf') {
    require_once __DIR__ . '/lib/fpdf/fpdf.php';

    function pdf_txt($s)
    {
        return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string) $s);
    }

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetMargins(18, 18, 18);
    $pdf->AddPage();
    $pdf->SetTitle('Receipt ' . receipt_no($receipt_id));

    $pdf->SetFont('Helvetica', 'B', 20);
    $pdf->Cell(0, 10, pdf_txt(APP_NAME), 0, 1);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 6, 'Official Payment Receipt', 0, 1);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(2);

    $pdf->SetFont('Helvetica', 'B', 14);
    $pdf->Cell(0, 8, pdf_txt(receipt_no($receipt_id)), 0, 1);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(0, 6, 'Payment Date: ' . fmt_date($receipt['payment_date']), 0, 1);
    $pdf->Cell(0, 6, 'Issued: ' . date('d M Y, H:i', strtotime($receipt['created_at'])), 0, 1);
    $pdf->Ln(4);

    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(63, 6, 'Tenant', 0, 0);
    $pdf->Cell(63, 6, 'Property', 0, 0);
    $pdf->Cell(0, 6, 'Reference', 0, 1);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(63, 6, pdf_txt($receipt['first_name'] . ' ' . $receipt['surname']), 0, 0);
    $pdf->Cell(63, 6, pdf_txt($receipt['property_name'] . ' - ' . $receipt['unit_name']), 0, 0);
    $pdf->Cell(0, 6, pdf_txt($receipt['reference_code'] ?: 'N/A'), 0, 1);
    $pdf->Cell(63, 6, 'ID: ' . pdf_txt($receipt['tenant_id']), 0, 0);
    $pdf->Cell(63, 6, 'Method: ' . pdf_txt($receipt['payment_method']), 0, 0);
    $pdf->Cell(0, 6, 'Received By: ' . pdf_txt($receivedBy), 0, 1);
    $pdf->Cell(63, 6, 'Phone: ' . pdf_txt($receipt['tenant_phone'] ?: 'N/A'), 0, 0);
    if (!empty($receipt['property_address'])) {
        $pdf->Cell(0, 6, pdf_txt($receipt['property_address']), 0, 1);
    } else {
        $pdf->Ln(6);
    }
    $pdf->Ln(4);
    if (!empty($receipt['remarks'])) {
        $pdf->SetFont('Helvetica', 'I', 9);
        $pdf->MultiCell(0, 5, 'Remarks: ' . pdf_txt($receipt['remarks']));
        $pdf->Ln(2);
    }

    $pdf->SetFillColor(240, 240, 240);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->Cell(90, 8, 'Payment Period (Due Date)', 1, 0, 'L', true);
    $pdf->Cell(40, 8, 'Tax', 1, 0, 'R', true);
    $pdf->Cell(0, 8, 'Amount Paid', 1, 1, 'R', true);
    $pdf->SetFont('Helvetica', '', 10);
    foreach ($breakdowns as $b) {
        $pdf->Cell(90, 8, fmt_date($b['payment_due_date']), 1, 0, 'L');
        $pdf->Cell(40, 8, pdf_txt(money($b['tax_amount'])), 1, 0, 'R');
        $pdf->Cell(0, 8, pdf_txt(money($b['amount_paid'])), 1, 1, 'R');
    }
    $pdf->Ln(4);

    $subtotal = $receipt['total_amount'] - ($receipt['total_amount'] * ($receipt['tax_rate'] / 100));
    $tax = $receipt['total_amount'] * ($receipt['tax_rate'] / 100);

    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(150, 6, 'Subtotal:', 0, 0, 'R');
    $pdf->Cell(0, 6, pdf_txt(money($subtotal)), 0, 1, 'R');
    $pdf->Cell(150, 6, 'Tax (' . $receipt['tax_rate'] . '%):', 0, 0, 'R');
    $pdf->Cell(0, 6, pdf_txt(money($tax)), 0, 1, 'R');
    $pdf->SetFont('Helvetica', 'B', 12);
    $pdf->Cell(150, 8, 'Total:', 0, 0, 'R');
    $pdf->Cell(0, 8, pdf_txt(money($receipt['total_amount'])), 0, 1, 'R');

    $pdf->Ln(20);
    $pdf->SetFont('Helvetica', '', 9);
    $y = $pdf->GetY();
    $pdf->Line(18, $y, 78, $y);
    $pdf->Line(130, $y, 190, $y);
    $pdf->SetXY(18, $y + 1);
    $pdf->Cell(60, 5, 'Tenant Signature', 0, 0, 'C');
    $pdf->SetXY(130, $y + 1);
    $pdf->Cell(60, 5, pdf_txt('Received By: ' . $receivedBy), 0, 0, 'C');

    $pdf->SetY(-20);
    $pdf->SetFont('Helvetica', 'I', 8);
    $pdf->SetTextColor(130, 130, 130);
    $pdf->Cell(0, 5, 'Thank you for your payment. This is a computer-generated receipt.', 0, 0, 'C');

    $pdf->Output('D', 'Receipt_' . receipt_no($receipt_id) . '.pdf');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Receipt #<?php echo receipt_no($receipt_id); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

</head>

<body>

    <div class="print-btn-container d-flex gap-2 justify-content-center">
        <button onclick="window.print()" class="btn btn-outline-primary btn-lg px-4 shadow">
            <i class="fas fa-print me-2"></i> Print
        </button>
        <a href="receipt.php?id=<?php echo (int) $receipt_id; ?>&format=pdf" class="btn btn-primary btn-lg px-4 shadow">
            <i class="fas fa-file-pdf me-2"></i> Download PDF
        </a>
    </div>

    <div class="receipt-container">
        <div class="receipt-header d-flex justify-content-between align-items-center">
            <div>
                <div class="receipt-title">Receipt</div>
                <div class="text-muted">Official Payment Confirmation</div>
            </div>
            <div class="text-end">
                <h4 class="mb-0 fw-bold"><?php echo receipt_no($receipt_id); ?></h4>
                <p class="text-muted mb-0">Payment Date: <?php echo fmt_date($receipt['payment_date']); ?></p>
                <p class="text-muted mb-0" style="font-size: 0.8rem;">Issued:
                    <?php echo date('d M Y, H:i', strtotime($receipt['created_at'])); ?>
                </p>
            </div>
        </div>

        <div class="info-section">
            <div class="info-block">
                <h6>Tenant Details</h6>
                <p><?php echo h($receipt['first_name'] . ' ' . $receipt['surname']); ?></p>
                <p>ID: <?php echo h($receipt['tenant_id']); ?></p>
                <p>Phone: <?php echo h($receipt['tenant_phone'] ?: 'N/A'); ?></p>
            </div>
            <div class="info-block">
                <h6>Property Details</h6>
                <p><?php echo h($receipt['property_name']); ?> - <?php echo h($receipt['unit_name']); ?></p>
                <p><?php echo h($receipt['property_address'] ?: ''); ?></p>
                <p>Method: <?php echo h($receipt['payment_method']); ?></p>
            </div>
            <div class="info-block text-end">
                <h6>Reference Code</h6>
                <p><?php echo h($receipt['reference_code'] ?: 'N/A'); ?></p>
                <p>Received By: <?php echo h($receivedBy); ?></p>
            </div>
        </div>
        <?php if (!empty($receipt['remarks'])): ?>
            <div class="mb-3">
                <h6 class="small text-muted mb-1">Remarks</h6>
                <p class="small"><?php echo h($receipt['remarks']); ?></p>
            </div>
        <?php endif; ?>

        <table class="table table-receipt">
            <thead>
                <tr>
                    <th>Payment Period (Due Date)</th>
                    <th class="text-end">Tax Amount</th>
                    <th class="text-end">Amount Paid</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($breakdowns as $b): ?>
                    <tr>
                        <td><?php echo fmt_date($b['payment_due_date']); ?></td>
                        <td class="text-end"><?php echo money($b['tax_amount']); ?></td>
                        <td class="text-end"><?php echo money($b['amount_paid']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="total-section">
            <div class="total-row">
                <span>Subtotal:</span>
                <span><?php echo money($receipt['total_amount'] - ($receipt['total_amount'] * ($receipt['tax_rate'] / 100))); ?></span>
            </div>
            <div class="total-row">
                <span>Tax (<?php echo $receipt['tax_rate']; ?>%):</span>
                <span><?php echo money($receipt['total_amount'] * ($receipt['tax_rate'] / 100)); ?></span>
            </div>
            <div class="total-row grand-total">
                <span>Total:</span>
                <span><?php echo money($receipt['total_amount']); ?></span>
            </div>
        </div>

        <div style="clear: both;"></div>

        <div class="mt-5 pt-5 d-flex justify-content-between">
            <div class="text-center" style="width: 200px; border-top: 1px solid #000; padding-top: 10px;">
                <p class="small mb-0">Tenant Signature</p>
            </div>
            <div class="text-center" style="width: 200px; border-top: 1px solid #000; padding-top: 10px;">
                <p class="small mb-0">Received By: <?php echo h($receivedBy); ?></p>
            </div>
        </div>

        <div class="footer-receipt">
            <p>Thank you for your payment. This is a computer-generated receipt.</p>
        </div>
    </div>

</body>

</html>