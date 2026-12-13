<?php

class UserError extends Exception
{
}

function payment_methods()
{
    return ['Cash', 'M-Pesa', 'Bank', 'Other'];
}

function expense_categories()
{
    return ['Repairs & Maintenance', 'Utilities', 'Property Tax', 'Insurance', 'Management Fees', 'Cleaning', 'Security', 'Legal & Professional', 'Marketing', 'Bad Debt / Write-off', 'Other'];
}

function valid_date($d)
{
    if (!is_string($d) || $d === '')
        return false;
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

function add_months($date, $n)
{
    $d = new DateTime($date);
    $day = (int) $d->format('j');
    $d->modify('first day of this month');
    $d->modify(($n >= 0 ? '+' : '') . $n . ' month');
    $last = (int) $d->format('t');
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, $last));
    return $d->format('Y-m-d');
}

function next_due_date($anchor, $current)
{
    for ($k = 0; $k < 600; $k++) {
        $d = add_months($anchor, $k);
        if ($d >= $current) {
            return $d === $current ? add_months($anchor, $k + 1) : add_months($current, 1);
        }
    }
    return add_months($current, 1);
}

function cycles_due($anchor, $today)
{
    // Counts scheduled due dates (anchor, anchor+1mo, anchor+2mo, ...) on or before $today.
    $count = 0;
    for ($k = 0; $k < 600; $k++) {
        if (add_months($anchor, $k) > $today) {
            break;
        }
        $count++;
    }
    return $count;
}

function previous_due_date($anchor, $currentDue)
{
    // The due date immediately before $currentDue on the anchor's own schedule.
    // (Not simply -1 month — that breaks once the schedule has crossed a shorter month.)
    for ($k = 0; $k < 600; $k++) {
        $d = add_months($anchor, $k);
        if ($d === $currentDue) {
            return $k > 0 ? add_months($anchor, $k - 1) : null;
        }
        if ($d > $currentDue) {
            break;
        }
    }
    return null;
}

function next_cycle_after($anchor, $afterDate)
{
    for ($k = 0; $k < 600; $k++) {
        $d = add_months($anchor, $k);
        if ($d > $afterDate) {
            return $d;
        }
    }
    return add_months($afterDate, 1);
}

function normalize_reference($r)
{
    if ($r === null || trim((string) $r) === '')
        return null;
    $r = strtoupper(trim((string) $r));
    if (!preg_match('/^[A-Z0-9\-]{5,30}$/', $r)) {
        throw new UserError('Transaction code must be 5-30 letters or numbers.');
    }
    return $r;
}

function receipt_no($id)
{
    return 'RR-' . str_pad((string) (int) $id, 6, '0', STR_PAD_LEFT);
}


function plan_payment_allocation($amount, $firstDue, $anchor, $cycleInfoFn, $maxCycles = 24)
{
    $remaining = round((float) $amount, 2);
    $due = $firstDue;
    $plan = [];
    $guard = 0;

    while ($remaining > 0.004) {
        if (++$guard > 240)
            throw new UserError('Payment covers too many months.');
        $info = call_user_func($cycleInfoFn, $due);
        $needRent = round((float) $info['need_rent'], 2);
        $paid = round((float) $info['paid'], 2);
        $need = round($needRent - $paid, 2);

        if ($need <= 0.004) {
            $due = next_due_date($anchor, $due);
            continue;
        }
        if (count($plan) >= $maxCycles)
            throw new UserError('Payment covers too many months.');

        $apply = round(min($remaining, $need), 2);
        $totalPaid = round($paid + $apply, 2);
        $complete = $totalPaid >= $needRent - 0.005;

        $plan[] = [
            'due' => $due,
            'apply' => $apply,
            'base_rent' => $needRent,
            'status' => $complete ? 'Paid' : 'Partial',
            'under' => $complete ? 0.0 : round($needRent - $totalPaid, 2),
        ];
        $remaining = round($remaining - $apply, 2);

        if ($complete) {
            $due = next_due_date($anchor, $due);
        } else {
            break;
        }
    }
    return ['plan' => $plan, 'next_due' => $due];
}

function lease_rent_changes($leaseId)
{
    static $cache = [];
    $leaseId = (int) $leaseId;
    if (!isset($cache[$leaseId])) {
        $cache[$leaseId] = db_all(
            "SELECT effective_date, new_rent
             FROM rent_changes
             WHERE lease_id = ?
             ORDER BY effective_date ASC, id ASC",
            'i',
            [$leaseId]
        );
    }
    return $cache[$leaseId];
}

function rent_for_cycle($leaseId, $dueDate, $baseRent)
{
    $rent = (float) $baseRent;
    foreach (lease_rent_changes($leaseId) as $chg) {
        if ($chg['effective_date'] <= $dueDate) {
            $rent = (float) $chg['new_rent'];
        } else {
            break;
        }
    }
    return $rent;
}


function cycle_paid($leaseId, $dueDate)
{
    $ym = substr((string) $dueDate, 0, 7);
    return (float) db_value(
        "SELECT COALESCE(SUM(p.amount_paid), 0) 
         FROM payments p 
         JOIN receipts r ON p.receipt_id = r.id 
         WHERE p.lease_id = ? AND DATE_FORMAT(p.payment_due_date, '%Y-%m') = ? AND r.received_by IS NOT NULL",
        'is',
        [(int) $leaseId, $ym]
    );
}

function first_unpaid_cycle($leaseId, $anchorDate, $baseRent, $fallbackDue, $totalPaid = null)
{
    if ($totalPaid === null) {
        $totalPaid = (float) db_value(
            "SELECT COALESCE(SUM(p.amount_paid), 0) 
             FROM payments p 
             JOIN receipts r ON p.receipt_id = r.id 
             WHERE p.lease_id = ? AND r.received_by IS NOT NULL",
            'i',
            [(int) $leaseId]
        );
    }

    $remaining = round((float) $totalPaid, 2);
    for ($k = 0; $k < 600; $k++) {
        $cycleDue = add_months($anchorDate, $k);
        $cycleRent = rent_for_cycle($leaseId, $cycleDue, $baseRent);
        $paidForCycle = min($remaining, $cycleRent);
        $remaining = round($remaining - $paidForCycle, 2);
        if ($paidForCycle < $cycleRent - 0.005) {
            return [
                'due' => $cycleDue,
                'rent' => $cycleRent,
                'paid' => round($paidForCycle, 2),
            ];
        }
    }

    $rent = rent_for_cycle($leaseId, $fallbackDue, $baseRent);
    return [
        'due' => $fallbackDue,
        'rent' => $rent,
        'paid' => 0.0,
    ];
}

function fetch_active_rentals()
{
    return db_all("SELECT p.id, p.property_name, p.unit_name, p.property_type, p.rent, p.deposit,
                          p.rent_due_date, p.move_in_date, p.tenant_id,
                          l.id AS lease_id, l.start_date, l.end_date, l.monthly_rent AS base_rent,
                          CONCAT(u.first_name, ' ', u.surname) AS tenant_name, u.first_name, u.phone_no, u.email
                   FROM properties p
                   JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
                   JOIN users u ON u.id_number = l.tenant_id
                   WHERE p.is_occupied = 'occupied'
                   ORDER BY p.property_name, p.unit_name");
}


function compute_arrears_from_totals($lease, $anchorDate, $base, $due, $totalPaid, $today)
{
    $out = [
        'owed' => 0.0,
        'cycles' => 0,
        'days' => 0,
        'first_due' => null,
        'next_due' => $due,
        'current_balance' => 0.0,
        'current_rent' => 0.0
    ];

    if (!$due)
        return $out;

    $lease = (int) $lease;
    $base = (float) $base;
    $totalPaid = round((float) $totalPaid, 2);

    $totalExpected = 0.0;
    $remainingPaid = $totalPaid;
    $overdueCycles = 0;
    $firstMissedDue = null;

    for ($k = 0; $k < 600; $k++) {
        $cycleDue = add_months($anchorDate, $k);
        if ($cycleDue > $today) {
            break;
        }
        $cycleRent = rent_for_cycle($lease, $cycleDue, $base);
        $totalExpected = round($totalExpected + $cycleRent, 2);

        $paidForCycle = min($remainingPaid, $cycleRent);
        $remainingPaid = round($remainingPaid - $paidForCycle, 2);

        if ($paidForCycle < $cycleRent - 0.005) {
            if ($firstMissedDue === null) {
                $firstMissedDue = $cycleDue;
            }
            $overdueCycles++;
        }
    }

    $owed = round($totalExpected - $totalPaid, 2);
    $out['owed'] = $owed;

    if ($owed > 0.004) {
        $out['cycles'] = $overdueCycles;
        $out['first_due'] = $firstMissedDue;
        $out['days'] = $firstMissedDue
            ? max(0, (int) floor((strtotime($today) - strtotime($firstMissedDue)) / 86400))
            : 0;
    }

    $firstUnpaid = first_unpaid_cycle($lease, $anchorDate, $base, $due, $totalPaid);
    $out['next_due'] = $firstUnpaid['due'];
    $out['current_rent'] = $firstUnpaid['rent'];
    $out['current_balance'] = round($firstUnpaid['rent'] - $firstUnpaid['paid'], 2);

    return $out;
}

function compute_arrears($r, $today = null)
{
    $today = $today ?: date('Y-m-d');
    $due = $r['rent_due_date'];
    if (!$due) {
        return compute_arrears_from_totals(0, $today, 0, null, 0, $today);
    }

    $lease = (int) $r['lease_id'];
    $base = (float) $r['base_rent'];
    $anchorDate = $r['move_in_date'] ?: $due;

    $totalPaid = (float) db_value(
        "SELECT COALESCE(SUM(p.amount_paid), 0) 
         FROM payments p 
         JOIN receipts r ON p.receipt_id = r.id 
         WHERE p.lease_id = ? AND r.received_by IS NOT NULL",
        'i',
        [$lease]
    );

    return compute_arrears_from_totals($lease, $anchorDate, $base, $due, $totalPaid, $today);
}

function reference_exists($code, $excludeDepositReqId = null)
{
    if ($code === null)
        return false;
    if ((int) db_value("SELECT COUNT(*) FROM receipts WHERE reference_code = ?", 's', [$code]) > 0)
        return true;
    if ((int) db_value("SELECT COUNT(*) FROM deposits WHERE reference_code = ? OR refund_reference = ?", 'ss', [$code, $code]) > 0)
        return true;
    if ($excludeDepositReqId !== null) {
        return (int) db_value(
            "SELECT COUNT(*) FROM deposit_payment_requests WHERE reference_code = ? AND status <> 'Declined' AND id <> ?",
            'si',
            [$code, (int) $excludeDepositReqId]
        ) > 0;
    }
    return (int) db_value(
        "SELECT COUNT(*) FROM deposit_payment_requests WHERE reference_code = ? AND status <> 'Declined'",
        's',
        [$code]
    ) > 0;
}

function with_reference_lock($code, callable $fn)
{
    if ($code === null) {
        return $fn();
    }
    $lockName = 'rr_ref_' . sha1($code);
    if ((int) db_value("SELECT GET_LOCK(?, 5)", 's', [$lockName]) !== 1) {
        throw new UserError('Could not verify transaction code. Please try again.');
    }
    try {
        return $fn();
    } finally {
        db_value("SELECT RELEASE_LOCK(?)", 's', [$lockName]);
    }
}


function record_payment($propertyId, $amount, $taxRate, $method, $reference, $paymentDate, $remarks = null)
{
    $amount = round((float) $amount, 2);
    $taxRate = (float) $taxRate;
    if ($amount <= 0)
        throw new UserError('Amount must be above 0.');
    if ($taxRate < 0 || $taxRate > 100)
        throw new UserError('Tax rate must be 0-100.');
    if (!in_array($method, payment_methods(), true))
        throw new UserError('Invalid method.');
    if (!valid_date($paymentDate))
        throw new UserError('Invalid date.');

    $reference = normalize_reference($reference);

    return with_reference_lock($reference, function () use ($propertyId, $amount, $taxRate, $method, $reference, $paymentDate, $remarks) {
        if (reference_exists($reference))
            throw new UserError('Transaction code already recorded.');

        $p = db_one("SELECT p.id, p.rent_due_date, p.move_in_date, p.tenant_id, l.id AS lease_id, l.monthly_rent
                 FROM properties p
                 JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
                 WHERE p.id = ? AND p.is_occupied = 'occupied' FOR UPDATE", 'i', [(int) $propertyId]);
        if (!$p || !$p['rent_due_date'])
            throw new UserError('Property not currently rented.');

        $currentRole = current_role();
        if ($currentRole !== 'admin' && (string) $p['tenant_id'] !== (string) current_user_id()) {
            throw new UserError('You are not authorized to record a payment for this property.');
        }

        $leaseId = (int) $p['lease_id'];
        $base = (float) $p['monthly_rent'];
        $anchor = $p['move_in_date'] ?: $p['rent_due_date'];

        $firstUnpaid = first_unpaid_cycle($leaseId, $anchor, $base, $p['rent_due_date']);
        $alloc = plan_payment_allocation($amount, $firstUnpaid['due'], $anchor, function ($due) use ($leaseId, $base) {
            return ['need_rent' => rent_for_cycle($leaseId, $due, $base), 'paid' => cycle_paid($leaseId, $due)];
        });
        $plan = $alloc['plan'];
        $receivedBy = ($currentRole === 'admin') ? current_user_id() : null;

        try {
            $receiptId = db_insert(
                "INSERT INTO receipts (property_id, lease_id, tenant_id, total_amount, payment_method, reference_code,
                                   payment_date, tax_rate, remarks, received_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iisdsssdss',
                [(int) $propertyId, $leaseId, $p['tenant_id'], $amount, $method, $reference, $paymentDate, $taxRate, $remarks, $receivedBy]
            );
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                throw new UserError('Transaction code already recorded.');
            }
            throw $e;
        }

        $totalTax = round($amount * $taxRate / 100, 2);
        $taxLeft = $totalTax;
        $n = count($plan);
        foreach ($plan as $i => $row) {
            $tax = ($i === $n - 1) ? $taxLeft : round($totalTax * $row['apply'] / $amount, 2);
            $taxLeft = round($taxLeft - $tax, 2);
            db_exec(
                "INSERT INTO payments (property_id, lease_id, receipt_id, tenant_id, amount_paid, payment_date,
                                   payment_due_date, base_rent, tax_rate, tax_amount, overpayment_amount,
                                   underpayment_amount, payment_status, remarks)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)",
                'iiisdssddddss',
                [
                    (int) $propertyId,
                    $leaseId,
                    $receiptId,
                    $p['tenant_id'],
                    $row['apply'],
                    $paymentDate,
                    $row['due'],
                    $row['base_rent'],
                    $taxRate,
                    $tax,
                    $row['under'],
                    $row['status'],
                    $remarks
                ]
            );
        }

        db_exec("UPDATE properties SET rent_due_date = ? WHERE id = ?", 'si', [$alloc['next_due'], (int) $propertyId]);

        return ['receipt_id' => $receiptId, 'plan' => $plan, 'next_due' => $alloc['next_due']];
    });
}

function normalize_phone($p)
{
    $d = preg_replace('/\D+/', '', (string) $p);
    if ($d === '')
        return null;
    if (strpos($d, '254') !== 0) {
        if ($d[0] === '0')
            $d = '254' . substr($d, 1);
        elseif (strlen($d) === 9)
            $d = '254' . $d;
    }
    return preg_match('/^254[17]\d{8}$/', $d) ? '+' . $d : null;
}

function compute_arrears_optimized($r, $today = null)
{
    $today = $today ?: date('Y-m-d');
    $due = $r['rent_due_date'];
    if (!$due) {
        return compute_arrears_from_totals(0, $today, 0, null, 0, $today);
    }

    $lease = (int) $r['lease_id'];
    $base = (float) $r['monthly_rent'];
    $anchorDate = $r['move_in_date'] ?: $due;
    $totalPaid = (float) ($r['total_paid_approved'] ?? 0);

    return compute_arrears_from_totals($lease, $anchorDate, $base, $due, $totalPaid, $today);
}
