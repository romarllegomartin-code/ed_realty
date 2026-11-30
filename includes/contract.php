<?php
require_once __DIR__ . '/pdf.php';
require_once __DIR__ . '/payments.php';

/** Writes flowing text on 8.5 x 13 inch portrait pages, adding pages as needed. */
class ContractWriter
{
    public const LEFT = 54;      // 0.75 inch margin
    public const BOTTOM = 72;    // room for initials and page numbers

    public SimplePdf $pdf;
    public float $y = 0;
    public float $width;

    public function __construct()
    {
        $this->pdf = new SimplePdf(612, 936); // 8.5in x 13in at 72 points per inch
        $this->width = 612 - 2 * self::LEFT;
        $this->newPage();
    }

    public function newPage(): void
    {
        $this->pdf->addPage();
        $this->y = 54;
    }

    public function need(float $height): void
    {
        if ($this->y + $height > $this->pdf->h - self::BOTTOM) {
            $this->newPage();
        }
    }

    public function space(float $height): void
    {
        $this->y += $height;
    }

    public function paragraph(string $text, float $indent = 0, bool $bold = false, float $size = 10): void
    {
        foreach ($this->pdf->wrap($text, $this->width - $indent, $size, $bold) as $line) {
            $this->need($size + 4);
            $this->y += $size + 3.5;
            $this->pdf->text(self::LEFT + $indent, $this->y, $line, $size, $bold);
        }
        $this->y += 5;
    }

    public function heading(string $text): void
    {
        $this->need(58); // keep a heading together with the text that follows it
        $this->y += 7;
        $this->paragraph($text, 0, true, 10.5);
    }

    public function table(array $rows): void
    {
        foreach ($rows as $label => $value) {
            $left = $this->pdf->wrap($label, 190, 9, true);
            $right = $this->pdf->wrap($value, $this->width - 206, 9.5);
            $height = max(count($left), count($right)) * 12 + 6;
            $this->need($height);
            $this->pdf->rect(self::LEFT, $this->y, 200, $height, 'f3f4f6');
            foreach ($left as $i => $line) {
                $this->pdf->text(self::LEFT + 5, $this->y + 12 + $i * 12, $line, 9, true, '0b2559');
            }
            foreach ($right as $i => $line) {
                $this->pdf->text(self::LEFT + 206, $this->y + 12 + $i * 12, $line, 9.5);
            }
            $this->y += $height;
            $this->pdf->line(self::LEFT, $this->y, self::LEFT + $this->width, $this->y);
        }
        $this->y += 6;
    }

    public function blankLines(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->need(20);
            $this->y += 20;
            $this->pdf->line(self::LEFT, $this->y, self::LEFT + $this->width, $this->y, '6b7280');
        }
        $this->y += 8;
    }

    /** Two signature lines side by side: [name, caption] each. */
    public function signatures(array $left, array $right): void
    {
        $this->need(66);
        $this->y += 44;
        foreach ([self::LEFT => $left, self::LEFT + $this->width - 220 => $right] as $x => [$name, $caption]) {
            $this->pdf->text($x + 110, $this->y - 4, $name, 10, true, '1f2937', 'C');
            $this->pdf->line($x, $this->y, $x + 220, $this->y, '1f2937');
            $this->pdf->text($x + 110, $this->y + 12, $caption, 8.5, false, '4b5563', 'C');
        }
        $this->y += 20;
    }
}

function build_contract_pdf(array $s): string
{
    $w = new ContractWriter();
    $pdf = $w->pdf;
    $cash = $s['payment_type'] === 'cash';

    $pdf->jpeg(APP_ROOT . '/assets/images/logo.jpg', 54, 34, 125);
    $pdf->text(558, 58, COMPANY_PHONE . '  |  ' . COMPANY_EMAIL, 9, false, '4b5563', 'R');
    $pdf->text(558, 72, 'Office: ' . COMPANY_LOCATION, 9, false, '4b5563', 'R');
    $pdf->text(558, 90, 'Contract No. ' . $s['contract_number'], 9.5, true, '0b2559', 'R');
    $pdf->text(558, 104, 'Reference Ticket No. ' . $s['ticket_number'], 9, false, '4b5563', 'R');
    $pdf->rect(54, 120, 504, 3, 'd9a31a');
    $pdf->text(306, 148, 'CONTRACT TO SELL', 16, true, '0b2559', 'C');
    if ($s['status'] === 'void') {
        $pdf->text(306, 166, 'VOID - THIS RECORD HAS BEEN CANCELLED', 12, true, 'b91c1c', 'C');
    }
    $w->y = 170;

    $w->paragraph('This Contract to Sell is prepared on ' . date('F j, Y', strtotime($s['created_at'])) . ', and made and entered into at ____________________, Philippines, by and between:');
    $w->paragraph('SELLER: ' . strtoupper(COMPANY_NAME) . ', with office at ' . COMPANY_LOCATION . ', represented by ______________________________ in the capacity of ______________________ (the "SELLER");', 18);
    $w->paragraph('BUYER: ' . $s['buyer_name'] . ', ' . $s['buyer_age'] . ' years old, civil status ______________, citizenship ______________, residing at ' . $s['buyer_address'] . '; contact number ' . $s['buyer_contact'] . '; e-mail ' . $s['buyer_email'] . ' (the "BUYER").', 18);
    $w->paragraph('The parties agree as follows:');

    $w->heading('1. THE PROPERTY');
    $w->paragraph('The SELLER agrees to sell, and the BUYER agrees to buy, the following house and lot (the "Property"), subject to the terms of this Contract:');
    $w->table([
        'Model House' => $s['model_name'],
        'Model Description' => $s['model_description'],
        'Project / Block / Lot' => $s['property_location'] !== '' ? $s['property_location'] : '________________________________________',
        'Title No. (TCT / CCT)' => '________________________________________',
        'Lot Area / Floor Area' => '____________ sq. m.  /  ____________ sq. m.',
        'DHSUD License to Sell No.' => '________________________________________',
        'Target Turnover Date' => '________________________________________',
    ]);

    $w->heading('2. CONTRACT PRICE AND PAYMENT TERMS');
    $w->table(payment_rows($s));
    if ($cash) {
        $w->paragraph('The BUYER pays the Total Contract Price in cash. The amount is acknowledged as received only upon issuance of the corresponding official invoice or receipt by the SELLER. This Contract by itself is not proof of payment.');
    } else {
        $w->paragraph('The BUYER shall pay the Down Payment and then the monthly amortizations on or before each due date shown in Annex "A". Interest is computed on the outstanding balance. The monthly rate is the rate that compounds to the stated Effective Annual Interest Rate. The last payment includes any rounding difference. A payment is acknowledged only upon issuance of the corresponding official invoice or receipt; this Contract by itself is not proof of payment.');
    }
    $w->paragraph('Taxes, registration and transfer fees, notarial fees, association dues, utility connection charges and insurance are not included in the amounts above unless stated here. They shall be paid as follows:');
    $w->blankLines(2);

    $w->heading('3. OWNERSHIP AND TRANSFER OF TITLE');
    $w->paragraph('Ownership of the Property remains with the SELLER until the BUYER has fully paid the Total Contract Price and all other amounts due under this Contract. Upon full payment, the SELLER shall execute a Deed of Absolute Sale in favor of the BUYER and deliver the title and supporting documents as required by law.');

    $section = 4;
    if (!$cash) {
        $w->heading($section++ . '. BUYER PROTECTION UNDER REPUBLIC ACT NO. 6552 (MACEDA LAW)');
        $w->paragraph('The BUYER has the rights granted by Republic Act No. 6552, summarized below. The text of the law governs.');
        $w->paragraph('(a) If at least two years of installments have been paid and the BUYER defaults, the BUYER may pay the unpaid installments, without additional interest, within a grace period of one month for every year of installment payments made. This right may be used once every five years of the life of the Contract and its extensions.', 18);
        $w->paragraph('(b) If such a contract is cancelled, the SELLER shall refund the cash surrender value: 50% of total payments made and, after five years of installments, an additional 5% every year, not exceeding 90% of total payments made. Cancellation takes effect only 30 days after the BUYER receives the notice of cancellation or demand for rescission by notarial act, and upon full payment of the cash surrender value. Down payments, deposits or options are included in computing the number of installment payments made.', 18);
        $w->paragraph('(c) If less than two years of installments have been paid, the SELLER shall give a grace period of not less than 60 days from the date the installment became due. If the BUYER still fails to pay when it ends, the SELLER may cancel the Contract 30 days after the BUYER receives the notice of cancellation or demand for rescission by notarial act.', 18);
        $w->paragraph('(d) During the grace period and before actual cancellation, the BUYER may sell or assign these rights to another person, by notarial act, or reinstate the Contract by updating the account.', 18);
        $w->paragraph('(e) The BUYER may pay in advance any installment or the full unpaid balance at any time without interest, and may have the full payment of the price annotated on the certificate of title.', 18);
        $w->paragraph('Any provision of this Contract contrary to these rights is null and void. Penalties for late payment, if any and only as allowed by law:');
        $w->blankLines(1);
    }

    $w->heading($section++ . '. GENERAL PROVISIONS');
    $w->paragraph('This Contract is governed by the laws of the Republic of the Philippines, including Presidential Decree No. 957 where applicable. Nothing in it waives any right that the law does not allow to be waived. Notices shall be in writing and sent to the addresses stated above, without prejudice to any notarial notice required by law. Changes to this Contract are valid only if made in writing and signed by both parties. This Contract and its annexes state the entire agreement of the parties.');

    // The last clause moves with the signatures, so they never sit alone on a page.
    $remarkLines = $s['remarks'] !== '' ? count($pdf->wrap($s['remarks'], $w->width, 10)) + substr_count($s['remarks'], "\n") : 5;
    $w->need(330 + $remarkLines * 18);
    $w->heading($section++ . '. SPECIAL CONDITIONS');
    if ($s['remarks'] !== '') {
        foreach (explode("\n", $s['remarks']) as $line) {
            if (trim($line) !== '') {
                $w->paragraph($line);
            }
        }
    } else {
        $w->blankLines(3);
    }

    $w->need(260); // keep all signatures on one page
    $w->space(8);
    $w->paragraph('IN WITNESS WHEREOF, the parties have signed this Contract on ______________________ at ______________________________.');
    $w->signatures(['', 'SELLER - Authorized Representative, ' . COMPANY_NAME], [$s['buyer_name'], 'BUYER - Signature over Printed Name']);
    $w->signatures(['', 'Date Signed'], ['', "BUYER'S Spouse (if married) - Signature over Printed Name"]);
    $w->space(10);
    $w->paragraph('SIGNED IN THE PRESENCE OF:', 0, true);
    $w->signatures(['', 'Witness - Signature over Printed Name'], ['', 'Witness - Signature over Printed Name']);

    if (!$cash) {
        $plan = amortization((float) $s['loan_amount'], (float) $s['eir_annual'], (int) $s['term_months'], $s['first_due_date']);
        $columns = [['No.', 36], ['Due Date', 84], ['Payment (PHP)', 96], ['Interest (PHP)', 90], ['Principal (PHP)', 96], ['Balance (PHP)', 102]];
        $header = function () use ($w, $pdf, $columns, $s) {
            $w->newPage();
            $pdf->text(306, $w->y, 'ANNEX "A" - SCHEDULE OF MONTHLY AMORTIZATIONS', 11, true, '0b2559', 'C');
            $pdf->text(306, $w->y + 15, $s['contract_number'] . '  |  ' . $s['buyer_name'], 9, false, '4b5563', 'C');
            $w->y += 24;
            $pdf->rect(54, $w->y, 504, 17, '0b2559');
            $x = 54;
            foreach ($columns as $i => [$label, $width]) {
                $pdf->text($i < 2 ? $x + 4 : $x + $width - 4, $w->y + 12, $label, 8.5, true, 'ffffff', $i < 2 ? 'L' : 'R');
                $x += $width;
            }
            $w->y += 17;
        };
        $header();
        foreach ($plan['rows'] as $i => $row) {
            if ($w->y + 12 > $pdf->h - ContractWriter::BOTTOM) {
                $header();
            }
            if ($i % 2 === 1) {
                $pdf->rect(54, $w->y, 504, 12, 'f3f4f6');
            }
            $cells = [(string) $row['no'], date('M j, Y', strtotime($row['date'])), number_format($row['payment'], 2),
                number_format($row['interest'], 2), number_format($row['principal'], 2), number_format($row['balance'], 2)];
            $x = 54;
            foreach ($cells as $c => $cell) {
                $pdf->text($c < 2 ? $x + 4 : $x + $columns[$c][1] - 4, $w->y + 9, $cell, 8.5, false, '1f2937', $c < 2 ? 'L' : 'R');
                $x += $columns[$c][1];
            }
            $w->y += 12;
        }
        $w->need(20);
        $pdf->line(54, $w->y, 558, $w->y, '0b2559', 1);
        $pdf->text(58, $w->y + 13, 'TOTAL', 9, true);
        $pdf->text(54 + 216 - 4, $w->y + 13, number_format($plan['total_paid'], 2), 9, true, '1f2937', 'R');
        $pdf->text(54 + 306 - 4, $w->y + 13, number_format($plan['total_interest'], 2), 9, true, '1f2937', 'R');
        $pdf->text(54 + 402 - 4, $w->y + 13, number_format((float) $s['loan_amount'], 2), 9, true, '1f2937', 'R');
    }

    $total = $pdf->pageCount();
    for ($p = 0; $p < $total; $p++) {
        $pdf->setPage($p);
        $pdf->line(54, 880, 558, 880);
        $pdf->text(54, 894, $s['contract_number'] . '  |  Page ' . ($p + 1) . ' of ' . $total, 8, false, '6b7280');
        $pdf->text(558, 894, 'Initials:  Seller ________   Buyer ________', 8, false, '4b5563', 'R');
    }
    return $pdf->output();
}
