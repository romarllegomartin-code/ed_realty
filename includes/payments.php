<?php
/** Payment computations and records. Money is computed in centavos to avoid rounding drift. */

/** Monthly rate that compounds to the Effective Annual Interest Rate (EIR). */
function monthly_rate(float $eirPercent): float
{
    return pow(1 + $eirPercent / 100, 1 / 12) - 1;
}

/** Adds months to a date, keeping month-end dates valid (Jan 31 -> Feb 28 -> Mar 31). */
function add_months(string $date, int $months): string
{
    $start = new DateTime($date);
    $day = (int) $start->format('j');
    $target = (clone $start)->modify('first day of this month')->modify("+$months months");
    $target->setDate((int) $target->format('Y'), (int) $target->format('n'), min($day, (int) $target->format('t')));
    return $target->format('Y-m-d');
}

/**
 * Equal monthly amortization on a diminishing balance.
 * The last payment absorbs the centavo rounding differences.
 */
function amortization(float $loan, float $eirPercent, int $months, string $firstDue): array
{
    $balance = (int) round($loan * 100);
    $rate = monthly_rate($eirPercent);
    $payment = $rate > 0 ? $balance * $rate / (1 - pow(1 + $rate, -$months)) : $balance / $months;
    $payment = (int) round($payment);
    $rows = [];
    $totalInterest = 0;
    $totalPaid = 0;
    for ($n = 1; $n <= $months; $n++) {
        $interest = (int) round($balance * $rate);
        $principal = $n === $months ? $balance : min($balance, $payment - $interest);
        $due = $principal + $interest;
        $balance -= $principal;
        $totalInterest += $interest;
        $totalPaid += $due;
        $rows[] = [
            'no' => $n, 'date' => add_months($firstDue, $n - 1), 'payment' => $due / 100,
            'interest' => $interest / 100, 'principal' => $principal / 100, 'balance' => $balance / 100,
        ];
    }
    return [
        'monthly' => $payment / 100,
        'final' => $rows[$months - 1]['payment'],
        'total_interest' => $totalInterest / 100,
        'total_paid' => $totalPaid / 100,
        'rows' => $rows,
    ];
}

/** Reads a peso amount such as "1,850,000.50". Returns null if it is not a valid amount. */
function money_input(string $value): ?float
{
    $value = str_replace([',', ' ', '₱'], '', $value);
    return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) ? (float) $value : null;
}

/** Validates the payment form. Returns [error messages, payment columns or null]. */
function validate_payment(array $post, array $modelsById): array
{
    $errors = [];
    $model = $modelsById[(int) input($post, 'model_id')] ?? null;
    if (!$model) {
        $errors[] = 'Please choose a model house.';
    }
    $price = money_input(input($post, 'contract_price'));
    if ($price === null || $price < 1000 || $price > 999999999) {
        $errors[] = 'Please enter a valid total contract price.';
    }
    $location = input($post, 'property_location');
    $remarks = str_replace("\r\n", "\n", input($post, 'remarks'));
    if (text_length($location) > 200) {
        $errors[] = 'The project / block / lot is limited to 200 characters.';
    }
    if (text_length($remarks) > 600) {
        $errors[] = 'Special conditions are limited to 600 characters.';
    }

    $data = [
        'payment_type' => input($post, 'payment_type'), 'cash_amount' => 0, 'change_amount' => 0,
        'down_payment' => 0, 'loan_amount' => 0, 'eir_annual' => 0, 'term_months' => 0,
        'monthly_amortization' => 0, 'final_payment' => 0, 'total_interest' => 0, 'total_payable' => 0,
        'first_due_date' => null,
    ];

    if ($data['payment_type'] === 'cash') {
        $cash = money_input(input($post, 'cash_amount'));
        if ($cash === null || $cash > 999999999) {
            $errors[] = 'Please enter the cash amount.';
        } elseif ($price !== null && round($cash, 2) < round($price, 2)) {
            $errors[] = 'The cash amount is less than the contract price. For partial payment, choose Down Payment + Monthly Mortgage.';
        } elseif ($price !== null) {
            $data['cash_amount'] = $cash;
            $data['change_amount'] = round($cash - $price, 2);
            $data['total_payable'] = $price;
        }
    } elseif ($data['payment_type'] === 'installment') {
        $down = money_input(input($post, 'down_payment'));
        if ($down === null || $down <= 0 || ($price !== null && $down >= $price)) {
            $errors[] = 'The down payment must be more than zero and less than the contract price.';
        }
        $eir = input($post, 'eir_annual');
        if (!preg_match('/^\d{1,2}(\.\d{1,3})?$/', $eir) || (float) $eir > 36) {
            $errors[] = 'Enter the interest rate (EIR) from 0 to 36 percent per year, with up to 3 decimals.';
        }
        $months = filter_var(input($post, 'term_months'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 3, 'max_range' => 300]]);
        if ($months === false) {
            $errors[] = 'Please choose a term from 3 to 300 months.';
        }
        $firstDue = input($post, 'first_due_date');
        if (!valid_date($firstDue) || $firstDue < date('Y-m-d') || $firstDue > date('Y-m-d', strtotime('+1 year'))) {
            $errors[] = 'The first monthly due date must be between today and one year from today.';
        }
        if (!$errors) {
            $loan = round($price - $down, 2);
            if ($loan < 1000) {
                $errors[] = 'The balance to be financed must be at least PHP 1,000.';
            } else {
                $plan = amortization($loan, (float) $eir, $months, $firstDue);
                if ($plan['final'] <= 0) {
                    // Only possible for very small loans spread over very long terms.
                    $errors[] = 'This balance is too small for that term. Please choose fewer months or a smaller down payment.';
                }
                $data = array_merge($data, [
                    'down_payment' => $down, 'loan_amount' => $loan, 'eir_annual' => (float) $eir,
                    'term_months' => $months, 'monthly_amortization' => $plan['monthly'],
                    'final_payment' => $plan['final'], 'total_interest' => $plan['total_interest'],
                    'total_payable' => round($down + $plan['total_paid'], 2), 'first_due_date' => $firstDue,
                ]);
            }
        }
    } else {
        $errors[] = 'Please choose a payment option.';
    }

    if ($errors) {
        return [$errors, null];
    }
    return [[], [
        'model_id' => (int) $model['id'], 'model_name' => $model['name'], 'model_description' => $model['description'],
        'property_location' => $location, 'contract_price' => $price, 'remarks' => $remarks,
    ] + $data];
}

function backup_sale(int $saleId, string $event): void
{
    $sale = find_sale($saleId);
    db()->prepare('INSERT INTO sales_backup (sale_id, event, snapshot) VALUES (?,?,?)')
        ->execute([$saleId, $event, json_encode($sale, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
}

/** Saves the payment record. Throws PDOException if this client already has an active one. */
function save_sale(array $inquiry, array $payment): string
{
    $record = [
        'inquiry_id' => $inquiry['id'], 'active_inquiry_id' => $inquiry['id'],
        'ticket_number' => $inquiry['ticket_number'], 'buyer_name' => $inquiry['full_name'],
        'buyer_age' => $inquiry['age'], 'buyer_address' => $inquiry['address'],
        'buyer_contact' => $inquiry['contact_number'], 'buyer_email' => $inquiry['email'],
    ] + $payment + ['created_by' => $_SESSION['user']['username'], 'created_at' => date('Y-m-d H:i:s')];

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $columns = implode(',', array_keys($record));
        $marks = implode(',', array_fill(0, count($record), '?'));
        $pdo->prepare("INSERT INTO sales ($columns) VALUES ($marks)")->execute(array_values($record));
        $id = (int) $pdo->lastInsertId();
        $number = 'CTR-' . date('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE sales SET contract_number = ? WHERE id = ?')->execute([$number, $id]);
        backup_sale($id, 'created');
        log_activity('payment_saved', "$number ({$payment['payment_type']}) for ticket {$inquiry['ticket_number']}");
        $pdo->commit();
        return $number;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function find_sale(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM sales WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function active_sale(int $inquiryId): ?array
{
    $stmt = db()->prepare('SELECT * FROM sales WHERE active_inquiry_id = ?');
    $stmt->execute([$inquiryId]);
    return $stmt->fetch() ?: null;
}

function php_money($amount): string
{
    return 'PHP ' . number_format((float) $amount, 2);
}

function rate_text($value): string
{
    return rtrim(rtrim(number_format((float) $value, 3), '0'), '.') . '%';
}

/** Label => value pairs describing the payment, used on screen and in the contract. */
function payment_rows(array $s): array
{
    if ($s['payment_type'] === 'cash') {
        return [
            'Mode of Payment' => 'Cash',
            'Total Contract Price' => php_money($s['contract_price']),
            'Cash Amount Entered' => php_money($s['cash_amount']),
            'Change' => php_money($s['change_amount']),
        ];
    }
    $months = (int) $s['term_months'];
    return [
        'Mode of Payment' => 'Down Payment + Monthly Mortgage',
        'Total Contract Price' => php_money($s['contract_price']),
        'Down Payment' => php_money($s['down_payment']),
        'Amount Financed' => php_money($s['loan_amount']),
        'Effective Annual Interest Rate (EIR)' => rate_text($s['eir_annual']) . ' per year',
        'Equivalent Monthly Rate' => number_format(monthly_rate((float) $s['eir_annual']) * 100, 6) . '% per month, diminishing balance',
        'Term' => "$months months",
        'Monthly Amortization' => php_money($s['monthly_amortization']) . ' (principal and interest)',
        'Final (Last) Payment' => php_money($s['final_payment']),
        'First Due Date' => date('F j, Y', strtotime($s['first_due_date'])),
        'Last Due Date' => date('F j, Y', strtotime(add_months($s['first_due_date'], $months - 1))),
        'Total Interest (Finance Charge)' => php_money($s['total_interest']),
        'Finance Charge / Amount Financed' => number_format($s['total_interest'] / $s['loan_amount'] * 100, 2) . '% over the whole term',
        'Total of Down Payment and Amortizations' => php_money($s['total_payable']),
    ];
}
