<?php
/**
 * InCOWgnito Cattle Registration Certificate: page style.
 *
 * Reproduces the approved certificate design (A4, one page). This file only
 * draws the page. It does not read the database or check who may download it:
 * the page that calls it must do both.
 *
 * Needs TCPDF (vendor/autoload.php) and PHP's GD extension.
 */
class CertificatePdf extends TCPDF
{
    // Colours (red, green, blue)
    const MAROON = [107, 29, 49];    // #6B1D31 header, cow ID, section titles
    const WHITE  = [255, 255, 255];
    const LABEL  = [120, 110, 115];  // #786E73 field labels, key, footer
    const TEXT   = [40, 35, 38];     // #282326 field values
    const TABLE  = [40, 35, 42];     // #28232A ownership table
    const LIST_  = [70, 62, 66];     // #463E42 markings list
    const NOTE   = [90, 80, 85];     // #5A5055 photo and QR captions
    const BORDER = [225, 215, 218];  // #E1D7DA photo and drawing boxes
    const ROW    = [243, 234, 236];  // #F3EAEC table header
    const QR     = [33, 31, 46];     // #211F2E

    const LEFT = 15, WIDTH = 180, INSET = 16, GAP = 3; // millimetres
    const PAGE_END = 279;

    private $verifyUrl = '';

    public static function build(array $c): self
    {
        $pdf = new self('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->verifyUrl = $c['verify_url'];
        $pdf->SetTitle('Cattle Registration Certificate ' . $c['cow_id']);
        $pdf->setPrintHeader(false);
        $pdf->SetMargins(self::LEFT, 15, self::LEFT);
        $pdf->SetAutoPageBreak(false);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->AddPage();
        $pdf->banner($c);
        $pdf->details($c);
        $pdf->photos($c['photos']);
        $y = $pdf->markings($c['markings']);
        $pdf->history($c['history'], $y);
        return $pdf;
    }

    public function Footer()
    {
        // Set the font first: TCPDF's page-number placeholders depend on it.
        $this->SetFont('dejavusans', '', 7);
        $page = 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages();
        $this->SetTextColorArray(self::LABEL);
        $this->SetXY(159.5, 284.9);
        $this->Cell(35, 0, $page, 0, 0, 'L', false, '', 0, false, 'L');
        $this->line_('Valid only if the QR code opens a matching record, which shows the current owner: '
            . $this->verifyUrl, self::LEFT, 288.9, self::WIDTH, 7, self::LABEL);
    }

    /** One line of text on a baseline. Text too long for $w is squeezed to fit. */
    private function line_($text, $x, $baseline, $w, $size, $color, $bold = false, $align = 'L')
    {
        $this->SetFont('dejavusans', $bold ? 'B' : '', $size);
        $this->SetTextColorArray($color);
        $this->SetXY($x, $baseline);
        $this->Cell($w, 0, $text, 0, 0, $align, false, '', 1, false, 'L');
    }

    private function title($text, $baseline)
    {
        $this->line_($text, self::INSET, $baseline, 170, 11, self::MAROON, true);
    }

    private function box($x, $y, $w, $h)
    {
        $this->Rect($x, $y, $w, $h, 'D', ['all' => ['width' => 0.2, 'color' => self::BORDER]]);
    }

    /** Whole picture, centred in the space, never stretched. */
    private function picture($file, $x, $y, $w, $h)
    {
        if (!$file || !is_file($file) || !($size = getimagesize($file))) {
            $this->line_('Not available', $x, $y + $h / 2 + 1, $w, 7.5, self::NOTE, false, 'C');
            return;
        }
        $scale = min($w / $size[0], $h / $size[1]);
        $iw = $size[0] * $scale;
        $ih = $size[1] * $scale;
        $this->Image($file, $x + ($w - $iw) / 2, $y + ($h - $ih) / 2, $iw, $ih);
    }

    private function banner(array $c)
    {
        $this->Rect(0, 0, 210, 34, 'F', [], self::MAROON);
        $this->RoundedRect(14, 6, 22, 22, 3, '1111', 'F', [], self::WHITE);
        $this->picture(__DIR__ . '/logo.png', 15, 7, 20, 20);
        $this->line_('Cattle Registration Certificate', 40, 15.06, 155, 17, self::WHITE, true);
        $this->line_('InCOWgnito Cattle Registry · Accountable Form No. 53 record', 40, 21.1, 155, 9, self::WHITE);
        $this->line_('Printed ' . $c['printed_at'] . ' by ' . $c['printed_by'], 40, 26.42, 155, 7.5, self::WHITE);
    }

    private function details(array $c)
    {
        $this->line_($c['cow_id'], self::INSET, 48.44, 140, 20, self::MAROON, true);
        $rows = ['Owner' => 'owner', 'Breed' => 'breed', 'Sex' => 'sex', 'Purpose' => 'purpose',
            'Registered' => 'registered', 'Record status' => 'status', 'Location' => 'location'];
        $y = 55.24;
        foreach ($rows as $label => $key) {
            $this->line_($label, self::INSET, $y, 31, 9.5, self::LABEL);
            $this->line_($c[$key], 48, $y, 110, 9.5, self::TEXT);
            $y += 6.2;
        }
        $this->write2DBarcode($this->verifyUrl, 'QRCODE,L', 164.5, 41.5, 29, 29,
            ['border' => 0, 'padding' => 0, 'fgcolor' => self::QR, 'bgcolor' => false]);
        $this->line_('Scan to check this cow', 163, 73.24, 32, 6.5, self::NOTE, false, 'C');
        $this->line_('on InCOWgnito', 163, 76.1, 32, 6.5, self::NOTE, false, 'C');
    }

    private function photos(array $photos)
    {
        $this->title('Photos', 103.26);
        $w = (self::WIDTH - 3 * self::GAP) / 4;
        $x = self::LEFT;
        foreach (['front' => 'Front', 'back' => 'Back', 'left' => 'Left side', 'right' => 'Right side'] as $key => $caption) {
            $this->picture($photos[$key] ?? null, $x + 1, 106.4, $w - 2, 25);
            $this->box($x, 105.4, $w, 27);
            $this->line_($caption, $x, 135.82, $w, 7.5, self::NOTE, false, 'C');
            $x += $w + self::GAP;
        }
    }

    /** Draws both sides and returns the baseline where the next section starts. */
    private function markings(array $m)
    {
        $this->title('Form 53 markings', 144.25);
        $w = (self::WIDTH - self::GAP) / 2;
        $x = self::LEFT;
        $lines = 0;
        foreach (['right' => 'Kanang panig (Right Side)', 'left' => 'Kaliwang panig (Left Side)'] as $side => $name) {
            $this->line_($name, $x + 1, 149.93, $w - 2, 8.5, self::TEXT, true);
            $this->picture($m[$side]['drawing'] ?? null, $x + 0.5, 152.4, $w - 1, 62.37);
            $this->box($x, 151.9, $w, 63.4);
            $list = $m[$side]['list'] ?? [];
            if (count($list) > 7) { // six marks, then a count of the rest
                $more = count($list) - 6;
                $list = array_slice($list, 0, 6);
                $list[] = "and $more smaller patches (see the drawing)";
            }
            foreach (array_values($list) as $i => $text) {
                $this->line_('• ' . $text, $x + 1, 218.87 + 3.307 * $i, $w - 2, 7.5, self::LIST_);
            }
            $lines = max($lines, count($list));
            $x += $w + self::GAP;
        }
        $y = 218.87 + 3.307 * $lines + 1.83;
        $this->line_('Key: coloured areas are coat patches found by the AI and checked by the owner; dark red = brand, '
            . 'dashed line = scar, blue spiral = cowlick,', self::INSET, $y, 178, 7, self::LABEL);
        $this->line_('red V = slit ear (drawn by the owner).', self::INSET, $y + 3.07, 178, 7, self::LABEL);
        return $y + 9.63;
    }

    private function history(array $rows, $y)
    {
        $this->title('Ownership history', $y);
        $y = $this->historyHead($y + 2.14);
        foreach ($rows as $r) {
            if ($y + 6.6 > self::PAGE_END) {
                $this->AddPage();
                $this->title('Ownership history (continued)', 20);
                $y = $this->historyHead(22.14);
            }
            $current = empty($r['to']);
            $this->historyRow([$r['owner'] . ($current ? ' (current)' : ''), $r['how'], $r['from'],
                $current ? 'now' : $r['to']], $y, $current);
            $y += 6.6;
        }
    }

    private function historyHead($y)
    {
        $this->Rect(self::LEFT, $y, self::WIDTH, 6.57, 'F', [], self::ROW);
        $this->historyRow(['Owner', 'How', 'From', 'To'], $y, true);
        return $y + 6.6;
    }

    private function historyRow(array $cells, $y, $bold)
    {
        $x = self::LEFT + 1.41;
        foreach ([68.4, 39.6, 36, 36] as $i => $w) {
            $this->line_($cells[$i], $x, $y + 4.31, $w - 3, 8.5, self::TABLE, $bold);
            $x += $w;
        }
    }
}
