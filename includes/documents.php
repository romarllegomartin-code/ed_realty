<?php
require_once __DIR__ . '/pdf.php';

function pdf_header(SimplePdf $pdf, string $title): void
{
    $pdf->jpeg(APP_ROOT . '/assets/images/logo.jpg', 36, 22, 120);
    $pdf->text($pdf->w - 36, 44, $title, 15, true, '0b2559', 'R');
    $pdf->text($pdf->w - 36, 61, COMPANY_PHONE . '  |  ' . COMPANY_EMAIL, 9, false, '4b5563', 'R');
    $pdf->text($pdf->w - 36, 74, 'Office: ' . COMPANY_LOCATION, 9, false, '4b5563', 'R');
    $pdf->rect(36, 104, $pdf->w - 72, 3, 'd9a31a');
}

function build_receipt_pdf(array $inquiry): string
{
    $pdf = new SimplePdf(); // A4 portrait
    $pdf->addPage();
    pdf_header($pdf, 'INQUIRY RECEIPT');

    $pdf->rect(36, 124, $pdf->w - 72, 54, '0b2559');
    $pdf->text($pdf->w / 2, 144, 'TICKET NUMBER', 9, false, 'ffffff', 'C');
    $pdf->text($pdf->w / 2, 167, $inquiry['ticket_number'], 20, true, 'f2c14e', 'C');

    $y = 208;
    foreach (receipt_rows($inquiry) as $label => $value) {
        $lines = $pdf->wrap($value, $pdf->w - 72 - 180, 11);
        $pdf->text(44, $y, $label, 10, true, '4b5563');
        foreach ($lines as $line) {
            $pdf->text(224, $y, $line, 11);
            $y += 15;
        }
        $pdf->line(36, $y - 5, $pdf->w - 36, $y - 5);
        $y += 14;
    }

    $y += 14;
    $pdf->text(36, $y, 'This receipt acknowledges your inquiry. It is not an official receipt of payment,', 9, false, '1f7a4d');
    $pdf->text(36, $y + 13, 'a reservation, or a price guarantee.', 9, false, '1f7a4d');
    $y += 75;
    $pdf->line(36, $y, 220, $y, '6b7280');
    $pdf->text(36, $y + 13, 'Authorized Representative', 9, false, '4b5563');
    $pdf->text($pdf->w - 36, $y + 13, 'Generated: ' . date('M j, Y g:i A'), 9, false, '6b7280', 'R');
    return $pdf->output();
}

function build_report_pdf(array $rows, string $summary): string
{
    $pdf = new SimplePdf(841.89, 595.28); // A4 landscape
    $columns = [ // label, width
        ['Ticket No.', 70], ['Submitted', 68], ['Name', 88], ['Age', 26], ['Complete Address', 136],
        ['Contact No.', 72], ['E-mail', 116], ['Model House', 98], ['Best Time to Reach', 95.89],
    ];
    $y = 0;
    $newPage = function () use ($pdf, $columns, &$y, $summary, $rows) {
        $pdf->addPage();
        pdf_header($pdf, 'CUSTOMER INQUIRIES REPORT');
        $pdf->text(36, 123, $summary . '  |  Total records: ' . count($rows), 9, false, '4b5563');
        $pdf->rect(36, 132, $pdf->w - 72, 20, '0b2559');
        $x = 36;
        foreach ($columns as [$label, $width]) {
            $pdf->text($x + 3, 145, $label, 8, true, 'ffffff');
            $x += $width;
        }
        $y = 152;
    };
    $newPage();

    foreach ($rows as $i => $r) {
        $cells = [
            $r['ticket_number'], nice_date($r['created_at']), $r['full_name'], (string) $r['age'], $r['address'],
            $r['contact_number'], $r['email'], $r['model_name'], nice_date($r['preferred_at']),
        ];
        $wrapped = [];
        foreach ($cells as $c => $cell) {
            $wrapped[] = $pdf->wrap($cell, $columns[$c][1] - 6, 8);
        }
        $height = max(array_map('count', $wrapped)) * 10 + 8;
        if ($y + $height > $pdf->h - 40) {
            $newPage();
        }
        if ($i % 2 === 1) {
            $pdf->rect(36, $y, $pdf->w - 72, $height, 'f3f4f6');
        }
        $x = 36;
        foreach ($wrapped as $c => $lines) {
            foreach ($lines as $n => $line) {
                $pdf->text($x + 3, $y + 12 + $n * 10, $line, 8);
            }
            $x += $columns[$c][1];
        }
        $y += $height;
        $pdf->line(36, $y, $pdf->w - 36, $y);
    }
    if (!$rows) {
        $pdf->text($pdf->w / 2, 180, 'No inquiries match the selected filters.', 10, false, '6b7280', 'C');
    }

    $total = $pdf->pageCount();
    for ($p = 0; $p < $total; $p++) {
        $pdf->setPage($p);
        $pdf->text(36, $pdf->h - 20, 'Generated ' . date('M j, Y g:i A') . ' - Confidential customer information', 8, false, '6b7280');
        $pdf->text($pdf->w - 36, $pdf->h - 20, 'Page ' . ($p + 1) . ' of ' . $total, 8, false, '6b7280', 'R');
    }
    return $pdf->output();
}
