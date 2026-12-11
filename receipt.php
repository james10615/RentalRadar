<?php
require_once 'helpers.php';
require_login();

$receipt_id = (int) ($_GET['id'] ?? 0);
if ($receipt_id <= 0) {
    die("Invalid receipt ID.");
}

$receipt = db_one(
    "SELECT r.*, u.first_name, u.surname, u.id_number as tenant_id, u.phone_no as tenant_phone, u.email AS tenant_email,
            pr.property_name, pr.unit_name, pr.property_type, pr.address AS property_address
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
    "SELECT payment_due_date, base_rent, tax_amount, amount_paid 
     FROM payments 
     WHERE receipt_id = ? 
     ORDER BY payment_due_date ASC",
    'i',
    [$receipt_id]
);

$receiver = $receipt['received_by']
    ? db_one("SELECT CONCAT(first_name, ' ', surname) as name FROM users WHERE id_number = ?", 's', [$receipt['received_by']])
    : null;
$receivedBy = $receiver ? $receiver['name'] : ($receipt['received_by'] ? 'System Admin' : 'Pending Approval');
$isApproved = !is_null($receipt['received_by']);
$statusText = $isApproved ? 'PAID' : 'PENDING APPROVAL';
$tax = (float) $receipt['total_amount'] * ((float) $receipt['tax_rate'] / 100);
$subtotal = (float) $receipt['total_amount'] - $tax;
$receiptNo = receipt_no($receipt_id);

if (($_GET['format'] ?? '') === 'pdf') {
    require_once __DIR__ . '/lib/fpdf/fpdf.php';

    function pdf_txt($s)
    {
        return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string) $s);
    }

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetMargins(16, 16, 16);
    $pdf->SetAutoPageBreak(true, 22);
    $pdf->AddPage();
    $pdf->SetTitle('Receipt ' . $receiptNo);

    // Top dark header banner
    $pdf->SetFillColor(15, 23, 42);
    $pdf->Rect(0, 0, 210, 38, 'F');

    $pdf->SetXY(16, 10);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Helvetica', 'B', 18);
    $pdf->Cell(110, 8, pdf_txt(APP_NAME), 0, 0, 'L');

    $pdf->SetFont('Helvetica', 'B', 13);
    $pdf->Cell(0, 8, pdf_txt($receiptNo), 0, 1, 'R');

    $pdf->SetX(16);
    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetTextColor(203, 213, 225);
    $pdf->Cell(110, 6, 'Official Payment Receipt', 0, 0, 'L');

    $pdf->SetFont('Helvetica', 'B', 9);
    if ($isApproved) {
        $pdf->SetTextColor(134, 239, 172);
    } else {
        $pdf->SetTextColor(253, 224, 71);
    }
    $pdf->Cell(0, 6, pdf_txt($statusText), 0, 1, 'R');

    // Meta bar
    $pdf->SetY(44);
    $pdf->SetFillColor(248, 250, 252);
    $pdf->SetDrawColor(226, 232, 240);
    $pdf->Rect(16, 44, 178, 16, 'DF');

    $pdf->SetXY(20, 46.5);
    $pdf->SetFont('Helvetica', 'B', 7.5);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(44, 4, 'PAYMENT DATE', 0, 0);
    $pdf->Cell(46, 4, 'ISSUED AT', 0, 0);
    $pdf->Cell(44, 4, 'PAYMENT METHOD', 0, 0);
    $pdf->Cell(0, 4, 'REFERENCE CODE', 0, 1);

    $pdf->SetX(20);
    $pdf->SetFont('Helvetica', 'B', 9.5);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->Cell(44, 6, pdf_txt(fmt_date($receipt['payment_date'])), 0, 0);
    $pdf->Cell(46, 6, pdf_txt(date('d M Y, H:i', strtotime($receipt['created_at']))), 0, 0);
    $pdf->Cell(44, 6, pdf_txt($receipt['payment_method'] ?: 'N/A'), 0, 0);
    $pdf->Cell(0, 6, pdf_txt($receipt['reference_code'] ?: 'N/A'), 0, 1);

    // Two-column Tenant & Property cards
    $cardY = 66;
    $cardH = 34;
    $pdf->SetFillColor(255, 255, 255);
    $pdf->SetDrawColor(226, 232, 240);
    $pdf->Rect(16, $cardY, 86, $cardH, 'D');
    $pdf->Rect(108, $cardY, 86, $cardH, 'D');

    $pdf->SetXY(20, $cardY + 3.5);
    $pdf->SetFont('Helvetica', 'B', 8);
    $pdf->SetTextColor(37, 99, 235);
    $pdf->Cell(78, 4.5, 'BILLED TO (TENANT)', 0, 1);
    $pdf->SetX(20);
    $pdf->SetFont('Helvetica', 'B', 10.5);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->Cell(78, 6, pdf_txt($receipt['first_name'] . ' ' . $receipt['surname']), 0, 1);
    $pdf->SetX(20);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(78, 5, pdf_txt('ID / Passport: ' . $receipt['tenant_id']), 0, 1);
    $pdf->SetX(20);
    $pdf->Cell(78, 5, pdf_txt('Phone: ' . ($receipt['tenant_phone'] ?: 'N/A')), 0, 1);
    $pdf->SetX(20);
    $pdf->Cell(78, 5, pdf_txt('Email: ' . ($receipt['tenant_email'] ?: 'N/A')), 0, 1);

    $pdf->SetXY(112, $cardY + 3.5);
    $pdf->SetFont('Helvetica', 'B', 8);
    $pdf->SetTextColor(37, 99, 235);
    $pdf->Cell(78, 4.5, 'PROPERTY & RECEIVER', 0, 1);
    $pdf->SetX(112);
    $pdf->SetFont('Helvetica', 'B', 10.5);
    $pdf->SetTextColor(15, 23, 42);
    $unitLabel = trim(($receipt['property_name'] ?? '') . ' - ' . ($receipt['unit_name'] ?? ''), ' -');
    $pdf->Cell(78, 6, pdf_txt($unitLabel ?: 'N/A'), 0, 1);
    $pdf->SetX(112);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(71, 85, 105);
    $typeAddr = trim(($receipt['property_type'] ?? '') . (!empty($receipt['property_address']) ? ' | ' . $receipt['property_address'] : ''), ' |');
    $pdf->Cell(78, 5, pdf_txt($typeAddr ?: 'Residential Unit'), 0, 1);
    $pdf->SetX(112);
    $pdf->Cell(78, 5, pdf_txt('Received By: ' . $receivedBy), 0, 1);

    $pdf->SetY($cardY + $cardH + 6);

    if (!empty($receipt['remarks'])) {
        $pdf->SetFillColor(239, 246, 255);
        $pdf->SetDrawColor(191, 219, 254);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetTextColor(29, 78, 216);
        $pdf->Cell(0, 6, '  REMARKS', 'LTR', 1, 'L', true);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(30, 41, 59);
        $pdf->MultiCell(0, 5.5, '  ' . pdf_txt($receipt['remarks']), 'LBR', 'L', true);
        $pdf->Ln(5);
    }

    // Breakdown Table
    $pdf->SetFillColor(15, 23, 42);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetDrawColor(15, 23, 42);
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->Cell(74, 9, '  Payment Period (Due Date)', 1, 0, 'L', true);
    $pdf->Cell(34, 9, 'Base Rent', 1, 0, 'R', true);
    $pdf->Cell(32, 9, 'Tax', 1, 0, 'R', true);
    $pdf->Cell(38, 9, 'Amount Paid  ', 1, 1, 'R', true);

    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetDrawColor(226, 232, 240);
    $pdf->SetTextColor(30, 41, 59);
    foreach ($breakdowns as $i => $b) {
        $fill = ($i % 2 === 1);
        $pdf->SetFillColor(248, 250, 252);
        $pdf->Cell(74, 8.5, '  ' . pdf_txt(fmt_date($b['payment_due_date'])), 1, 0, 'L', $fill);
        $pdf->Cell(34, 8.5, pdf_txt(money($b['base_rent'])), 1, 0, 'R', $fill);
        $pdf->Cell(32, 8.5, pdf_txt(money($b['tax_amount'])), 1, 0, 'R', $fill);
        $pdf->Cell(38, 8.5, pdf_txt(money($b['amount_paid'])) . '  ', 1, 1, 'R', $fill);
    }

    $pdf->Ln(6);

    // Totals summary box
    $totX = 114;
    $pdf->SetX($totX);
    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(42, 6.5, 'Subtotal:', 0, 0, 'L');
    $pdf->SetTextColor(15, 23, 42);
    $pdf->Cell(38, 6.5, pdf_txt(money($subtotal)), 0, 1, 'R');

    $pdf->SetX($totX);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(42, 6.5, 'Tax (' . $receipt['tax_rate'] . '%):', 0, 0, 'L');
    $pdf->SetTextColor(15, 23, 42);
    $pdf->Cell(38, 6.5, pdf_txt(money($tax)), 0, 1, 'R');

    $pdf->Ln(1);
    $pdf->SetX($totX);
    $pdf->SetFillColor(239, 246, 255);
    $pdf->SetDrawColor(191, 219, 254);
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetTextColor(29, 78, 216);
    $pdf->Cell(42, 9.5, ' Total Paid:', 'LTB', 0, 'L', true);
    $pdf->Cell(38, 9.5, pdf_txt(money($receipt['total_amount'])) . ' ', 'RTB', 1, 'R', true);

    // Signatures
    $pdf->Ln(18);
    $pdf->SetDrawColor(148, 163, 184);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->SetFont('Helvetica', '', 8.5);
    $y = $pdf->GetY();
    $pdf->Line(16, $y, 78, $y);
    $pdf->Line(132, $y, 194, $y);
    $pdf->SetXY(16, $y + 2);
    $pdf->Cell(62, 5, 'Tenant Signature', 0, 0, 'C');
    $pdf->SetXY(132, $y + 2);
    $pdf->Cell(62, 5, pdf_txt('Received By: ' . $receivedBy), 0, 0, 'C');

    $pdf->SetY(-18);
    $pdf->SetFont('Helvetica', 'I', 8);
    $pdf->SetTextColor(148, 163, 184);
    $pdf->Cell(0, 5, pdf_txt('Thank you for your payment. Computer-generated receipt by ' . APP_NAME . '.'), 0, 0, 'C');

    $pdf->Output('D', 'Receipt_' . $receiptNo . '.pdf');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?php echo h($receiptNo); ?> - <?php echo h(APP_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Inter", sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            padding: 28px 16px;
        }

        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        .receipt-toolbar {
            max-width: 820px;
            margin: 0 auto 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .receipt-sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 18px 40px -15px rgba(15, 23, 42, 0.12);
        }

        .receipt-hero {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #fff;
            padding: 28px 32px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
        }

        .receipt-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .receipt-badge.is-paid {
            background: rgba(34, 197, 94, 0.18);
            color: #86efac;
            border: 1px solid rgba(134, 239, 172, 0.35);
        }

        .receipt-badge.is-pending {
            background: rgba(250, 204, 21, 0.18);
            color: #fde047;
            border: 1px solid rgba(253, 224, 71, 0.35);
        }

        .receipt-body {
            padding: 28px 32px;
        }

        .receipt-meta-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 14px 18px;
            margin-bottom: 22px;
        }

        .meta-lbl {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            margin-bottom: 2px;
        }

        .meta-val {
            font-size: 0.88rem;
            font-weight: 600;
            color: #0f172a;
        }

        .info-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            height: 100%;
        }

        .info-card-title {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #2563eb;
            margin-bottom: 8px;
        }

        .receipt-table thead th {
            background: #0f172a;
            color: #fff;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border: 0;
            padding: 11px 14px;
        }

        .receipt-table tbody td {
            padding: 11px 14px;
            font-size: 0.88rem;
            border-color: #f1f5f9;
        }

        .totals-box {
            width: 100%;
            max-width: 300px;
            margin-left: auto;
        }

        .totals-row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            font-size: 0.9rem;
            color: #475569;
        }

        .totals-grand {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
            border-radius: 12px;
            padding: 10px 14px;
            font-weight: 700;
            font-size: 1.05rem;
            margin-top: 6px;
        }

        @media (max-width: 640px) {
            .receipt-meta-strip {
                grid-template-columns: repeat(2, 1fr);
            }

            .receipt-hero,
            .receipt-body {
                padding: 20px;
            }
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .receipt-sheet {
                box-shadow: none;
                border: 1px solid #cbd5e1;
                border-radius: 0;
                max-width: 100%;
            }

            .receipt-hero {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>
    <div class="receipt-toolbar no-print">
        <button type="button" onclick="history.back()" class="btn btn-light border rounded-pill px-3">
            <i class="fas fa-arrow-left me-1"></i> Back
        </button>
        <div class="d-flex gap-2">
            <button type="button" onclick="window.print()" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fas fa-print me-2"></i> Print
            </button>
            <a href="receipt.php?id=<?php echo (int) $receipt_id; ?>&format=pdf"
                class="btn btn-primary rounded-pill px-4">
                <i class="fas fa-file-pdf me-2"></i> Download PDF
            </a>
        </div>
    </div>

    <div class="receipt-sheet">
        <div class="receipt-hero">
            <div>
                <div class="fs-4 fw-bold"><?php echo h(APP_NAME); ?></div>
                <div class="small text-white-50">Official Payment Receipt</div>
            </div>
            <div class="text-md-end">
                <div class="fs-5 fw-bold tabular-nums mb-1"><?php echo h($receiptNo); ?></div>
                <span class="receipt-badge <?php echo $isApproved ? 'is-paid' : 'is-pending'; ?>">
                    <i class="fas <?php echo $isApproved ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                    <?php echo h($statusText); ?>
                </span>
            </div>
        </div>

        <div class="receipt-body">
            <div class="receipt-meta-strip">
                <div>
                    <div class="meta-lbl">Payment Date</div>
                    <div class="meta-val tabular-nums"><?php echo fmt_date($receipt['payment_date']); ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Issued At</div>
                    <div class="meta-val tabular-nums">
                        <?php echo h(date('d M Y, H:i', strtotime($receipt['created_at']))); ?>
                    </div>
                </div>
                <div>
                    <div class="meta-lbl">Method</div>
                    <div class="meta-val"><?php echo h($receipt['payment_method'] ?: 'N/A'); ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Reference Code</div>
                    <div class="meta-val tabular-nums"><?php echo h($receipt['reference_code'] ?: 'N/A'); ?></div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="info-card">
                        <div class="info-card-title">Billed To (Tenant)</div>
                        <div class="fw-bold text-dark mb-1">
                            <?php echo h($receipt['first_name'] . ' ' . $receipt['surname']); ?>
                        </div>
                        <div class="small text-muted">ID / Passport: <?php echo h($receipt['tenant_id']); ?></div>
                        <div class="small text-muted">Phone: <?php echo h($receipt['tenant_phone'] ?: 'N/A'); ?></div>
                        <div class="small text-muted">Email: <?php echo h($receipt['tenant_email'] ?: 'N/A'); ?></div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="info-card">
                        <div class="info-card-title">Property &amp; Receiver</div>
                        <div class="fw-bold text-dark mb-1">
                            <?php echo h(trim(($receipt['property_name'] ?? '') . ' - ' . ($receipt['unit_name'] ?? ''), ' -') ?: 'N/A'); ?>
                        </div>
                        <div class="small text-muted">
                            <?php
                            $typeAddr = trim(($receipt['property_type'] ?? '') . (!empty($receipt['property_address']) ? ' · ' . $receipt['property_address'] : ''), ' ·');
                            echo h($typeAddr ?: 'Residential Unit');
                            ?>
                        </div>
                        <div class="small text-muted mt-1">Received By: <strong
                                class="text-dark"><?php echo h($receivedBy); ?></strong></div>
                    </div>
                </div>
            </div>

            <?php if (!empty($receipt['remarks'])): ?>
                <div class="alert alert-primary border-0 rounded-4 small mb-4">
                    <strong class="d-block mb-1"><i class="fas fa-comment-alt me-1"></i> Remarks</strong>
                    <?php echo h($receipt['remarks']); ?>
                </div>
            <?php endif; ?>

            <div class="table-responsive rounded-3 border mb-4 overflow-hidden">
                <table class="table table-striped mb-0 receipt-table align-middle">
                    <thead>
                        <tr>
                            <th>Payment Period (Due Date)</th>
                            <th class="text-end">Base Rent</th>
                            <th class="text-end">Tax Amount</th>
                            <th class="text-end">Amount Paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($breakdowns as $b): ?>
                            <tr>
                                <td class="fw-medium tabular-nums"><?php echo fmt_date($b['payment_due_date']); ?></td>
                                <td class="text-end tabular-nums"><?php echo money($b['base_rent']); ?></td>
                                <td class="text-end tabular-nums"><?php echo money($b['tax_amount']); ?></td>
                                <td class="text-end fw-semibold tabular-nums"><?php echo money($b['amount_paid']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="totals-box mb-5">
                <div class="totals-row">
                    <span>Subtotal</span>
                    <span class="tabular-nums fw-medium text-dark"><?php echo money($subtotal); ?></span>
                </div>
                <div class="totals-row">
                    <span>Tax (<?php echo h($receipt['tax_rate']); ?>%)</span>
                    <span class="tabular-nums fw-medium text-dark"><?php echo money($tax); ?></span>
                </div>
                <div class="totals-row totals-grand">
                    <span>Total Paid</span>
                    <span class="tabular-nums"><?php echo money($receipt['total_amount']); ?></span>
                </div>
            </div>

            <div class="d-flex justify-content-between pt-4 mt-4 gap-4">
                <div class="text-center border-top pt-2" style="width: 210px;">
                    <span class="small text-muted">Tenant Signature</span>
                </div>
                <div class="text-center border-top pt-2" style="width: 210px;">
                    <span class="small text-muted">Received By: <?php echo h($receivedBy); ?></span>
                </div>
            </div>

            <div class="text-center text-muted small mt-4 pt-3 border-top">
                Thank you for your payment. Computer-generated receipt by <?php echo h(APP_NAME); ?>.
            </div>
        </div>
    </div>
</body>

</html>