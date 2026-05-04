<?php
/**
 * TasteKart — receipt_pdf.php
 * Pure-PHP PDF receipt generator. No external libraries needed.
 * Outputs raw PDF bytes; caller sets headers and echoes the return value.
 */

class ReceiptPDF
{
    /* ── Page geometry (A4 in points, 1 pt = 1/72 inch) ── */
    private float $W = 595.28;
    private float $H = 841.89;
    private float $mx = 28.35 * 2.8346;  // ~28 mm margin

    /* ── PDF internals ── */
    private array  $objects  = [];
    private string $content  = '';
    private array  $offsets  = [];
    private int    $objCount = 0;

    /* ── Brand palette (R G B  0-1) ── */
    private array $FIRE      = [1.00, 0.302, 0.110];
    private array $FIRE2     = [1.00, 0.447, 0.251];
    private array $DARK_BG   = [0.075, 0.075, 0.102];
    private array $DARK_HDR  = [0.102, 0.102, 0.141];
    private array $DARK_CARD = [0.110, 0.110, 0.149];
    private array $DARK_ROW1 = [0.110, 0.110, 0.149];
    private array $DARK_ROW2 = [0.102, 0.102, 0.133];
    private array $GOLD      = [1.00, 0.722, 0.188];
    private array $WHITE     = [1.00, 1.00, 1.00];
    private array $OFF_WHITE = [0.941, 0.937, 0.914];
    private array $MUTED     = [0.541, 0.541, 0.604];
    private array $GREEN_OK  = [0.133, 0.773, 0.369];
    private array $AMBER     = [0.961, 0.620, 0.043];
    private array $BORDER    = [0.180, 0.180, 0.227];

    /* ── Running cursor ── */
    private float $y = 0.0;

    public function generate(array $data): string
    {
        $this->y = $this->H;   // start at top

        /* ── Content stream ── */
        $stream = '';
        $mx     = $this->mx;
        $cw     = $this->W - 2 * $mx;   // content width

        /* Full-page dark background */
        $stream .= $this->rect(0, 0, $this->W, $this->H, $this->DARK_BG);

        /* ── HEADER BAND ── */
        $hdrH = 200.0;
        $stream .= $this->rect(0, $this->H - $hdrH, $this->W, $hdrH, $this->DARK_HDR);

        /* Top fire stripe */
        $stream .= $this->rect(0, $this->H - 3, $this->W, 3, $this->FIRE);

        /* Bottom fire stripe of header */
        $stream .= $this->rect(0, $this->H - $hdrH, $this->W, 1.5, $this->FIRE);

        /* Logo text */
        $stream .= $this->text('TasteKart', $mx, $this->H - 55, 22, 'B', $this->WHITE);

        /* Tagline */
        $stream .= $this->text('Delicious food, delivered fast.', $mx, $this->H - 75, 9, '', $this->MUTED);

        /* RECEIPT badge */
        $bdgW = 58; $bdgH = 16; $bdgX = $mx; $bdgY = $this->H - 108;
        $stream .= $this->rect($bdgX, $bdgY, $bdgW, $bdgH, $this->FIRE, 3);
        $stream .= $this->textCentered('RECEIPT', $bdgX + $bdgW / 2, $bdgY + 5, 8, 'B', $this->WHITE);

        /* Order # */
        $stream .= $this->text('Order  #' . $data['id'], $mx, $this->H - 140, 18, 'B', $this->WHITE);

        /* Date — right-aligned */
        $stream .= $this->textRight($data['date'] ?? '', $this->W - $mx, $this->H - 108, 9, '', $this->MUTED);

        /* Status pill */
        $statusTxt = strtoupper($data['status'] ?? 'pending');
        $statusCol = $this->statusColor($data['status'] ?? '');
        $pilW = max(60, strlen($statusTxt) * 6.5 + 20);
        $pilX = $this->W - $mx - $pilW;
        $pilY = $this->H - 130;
        $stream .= $this->rect($pilX, $pilY, $pilW, 16, $statusCol, 3);
        $stream .= $this->textCentered($statusTxt, $pilX + $pilW / 2, $pilY + 5, 8, 'B', $this->WHITE);

        /* Restaurant */
        $stream .= $this->text($data['restaurant'] ?? '', $mx, $this->H - 175, 10, 'B', $this->FIRE2);

        /* ── BODY ── */
        $this->y = $this->H - $hdrH - 18;

        /* ORDER DETAILS section */
        $stream .= $this->sectionTitle('ORDER DETAILS', $mx, $cw);
        $stream .= $this->infoRow('Payment Method', $data['payment_method'] ?? 'N/A', $mx, $cw);
        $stream .= $this->infoRow('Estimated Delivery', $data['est_delivery'] ?? '30-45 min', $mx, $cw);
        $stream .= $this->infoRowDelivery('Delivery Address', $data['address'] ?? 'N/A', $mx, $cw);

        /* ITEMS section */
        $stream .= $this->sectionTitle('ITEMS ORDERED', $mx, $cw);
        $stream .= $this->itemsTable($data['items'] ?? [], $mx, $cw);

        /* SUMMARY section */
        $stream .= $this->sectionTitle('SUMMARY', $mx, $cw);
        $total    = (float)($data['total'] ?? 0);
        $subtotal = 0.0;
        foreach ($data['items'] ?? [] as $it) $subtotal += $it['price'] * $it['qty'];
        $delivery = max(0.0, $total - $subtotal);
        $stream .= $this->infoRow('Subtotal', 'BDT ' . number_format($subtotal, 2), $mx, $cw);
        $stream .= $this->infoRow('Delivery Fee', 'BDT ' . number_format($delivery, 2), $mx, $cw,
            $delivery > 0 ? $this->FIRE2 : $this->GREEN_OK);

        /* Total card */
        $this->y -= 6;
        $cardH = 30;
        $stream .= $this->rect($mx, $this->y - $cardH, $cw, $cardH, $this->DARK_CARD, 5);
        $stream .= $this->rectStroke($mx, $this->y - $cardH, $cw, $cardH, $this->FIRE, 5);
        $stream .= $this->text('TOTAL PAID', $mx + 10, $this->y - 19, 10, 'B', $this->MUTED);
        $stream .= $this->textRight('BDT ' . number_format($total, 2), $this->W - $mx - 10,
            $this->y - 19, 14, 'B', $this->FIRE);
        $this->y -= $cardH + 16;

        /* Dashed divider */
        $stream .= $this->dashedLine($mx, $this->y, $this->W - $mx, $this->BORDER);
        $this->y -= 20;

        /* Thank-you */
        $stream .= $this->textCentered('Thank you for your order!', $this->W / 2, $this->y, 13, 'B', $this->WHITE);
        $this->y -= 16;
        $stream .= $this->textCentered('We hope you enjoy every bite.', $this->W / 2, $this->y, 9, '', $this->MUTED);
        $this->y -= 28;

        /* Contact card */
        $ccH = 36;
        $stream .= $this->rect($mx, $this->y - $ccH, $cw, $ccH, $this->DARK_CARD, 5);
        $stream .= $this->text('+880 01792920637', $mx + 12, $this->y - 14, 9, 'B', $this->FIRE2);
        $stream .= $this->text('tastekart@gmail.com', $mx + 12, $this->y - 27, 8, '', $this->MUTED);
        $stream .= $this->textRight('www.tastekart.com', $this->W - $mx - 12, $this->y - 14, 8, '', $this->MUTED);
        $stream .= $this->textRight('© 2025 TasteKart. All rights reserved.',
            $this->W - $mx - 12, $this->y - 27, 7, '', $this->BORDER);
        $this->y -= $ccH + 12;

        /* Bottom fire bar */
        $stream .= $this->rect(0, 0, $this->W, 3, $this->FIRE);
        $stream .= $this->textCentered('Generated by TasteKart Receipt System',
            $this->W / 2, 5, 6.5, '', [0.20, 0.20, 0.27]);

        /* ── Assemble PDF ── */
        return $this->buildPDF($stream, $data['id']);
    }

    /* ═══════════ Drawing helpers ═══════════ */

    /** Filled (optionally rounded) rectangle */
    private function rect(float $x, float $y, float $w, float $h, array $col, float $r = 0): string
    {
        $s  = $this->setFill($col);
        if ($r > 0) {
            /* approximate rounded corners with 4 bezier curves */
            $r = min($r, min($w, $h) / 2);
            $k = 0.5523;
            $s .= sprintf("%.2f %.2f m\n", $x + $r, $y);
            $s .= sprintf("%.2f %.2f l\n", $x + $w - $r, $y);
            $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
                $x+$w-$r+$k*$r,$y, $x+$w,$y+$r-$k*$r, $x+$w,$y+$r);
            $s .= sprintf("%.2f %.2f l\n", $x + $w, $y + $h - $r);
            $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
                $x+$w,$y+$h-$r+$k*$r, $x+$w-$r+$k*$r,$y+$h, $x+$w-$r,$y+$h);
            $s .= sprintf("%.2f %.2f l\n", $x + $r, $y + $h);
            $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
                $x+$r-$k*$r,$y+$h, $x,$y+$h-$r+$k*$r, $x,$y+$h-$r);
            $s .= sprintf("%.2f %.2f l\n", $x, $y + $r);
            $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
                $x,$y+$r-$k*$r, $x+$r-$k*$r,$y, $x+$r,$y);
            $s .= "f\n";
        } else {
            $s .= sprintf("%.2f %.2f %.2f %.2f re f\n", $x, $y, $w, $h);
        }
        return $s;
    }

    /** Stroked (outline only) rounded rectangle */
    private function rectStroke(float $x, float $y, float $w, float $h, array $col, float $r = 0): string
    {
        $s  = $this->setStroke($col, 0.8);
        $r  = min($r, min($w, $h) / 2);
        $k  = 0.5523;
        $s .= sprintf("%.2f %.2f m\n", $x + $r, $y);
        $s .= sprintf("%.2f %.2f l\n", $x + $w - $r, $y);
        $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
            $x+$w-$r+$k*$r,$y, $x+$w,$y+$r-$k*$r, $x+$w,$y+$r);
        $s .= sprintf("%.2f %.2f l\n", $x + $w, $y + $h - $r);
        $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
            $x+$w,$y+$h-$r+$k*$r, $x+$w-$r+$k*$r,$y+$h, $x+$w-$r,$y+$h);
        $s .= sprintf("%.2f %.2f l\n", $x + $r, $y + $h);
        $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
            $x+$r-$k*$r,$y+$h, $x,$y+$h-$r+$k*$r, $x,$y+$h-$r);
        $s .= sprintf("%.2f %.2f l\n", $x, $y + $r);
        $s .= sprintf("%.2f %.2f %.2f %.2f %.2f %.2f c\n",
            $x,$y+$r-$k*$r, $x+$r-$k*$r,$y, $x+$r,$y);
        $s .= "S\n";
        return $s;
    }

    /** Plain text at absolute (x,y) from bottom-left */
    private function text(string $str, float $x, float $y, float $sz, string $weight, array $col): string
    {
        $fn = $weight === 'B' ? 'F2' : 'F1';
        $s  = $this->setFill($col);
        $s .= "BT\n";
        $s .= sprintf("/%s %.2f Tf\n", $fn, $sz);
        $s .= sprintf("%.2f %.2f Td\n", $x, $y);
        $s .= sprintf("(%s) Tj\n", $this->escapePDF($str));
        $s .= "ET\n";
        return $s;
    }

    /** Right-aligned text (x is the right edge) */
    private function textRight(string $str, float $rx, float $y, float $sz, string $weight, array $col): string
    {
        $fn    = $weight === 'B' ? 'F2' : 'F1';
        $width = $this->stringWidth($str, $sz);
        $x     = $rx - $width;
        return $this->text($str, $x, $y, $sz, $weight, $col);
    }

    /** Center-aligned text (cx is center x) */
    private function textCentered(string $str, float $cx, float $y, float $sz, string $weight, array $col): string
    {
        $width = $this->stringWidth($str, $sz);
        $x     = $cx - $width / 2;
        return $this->text($str, $x, $y, $sz, $weight, $col);
    }

    /** Dashed horizontal line */
    private function dashedLine(float $x1, float $y, float $x2, array $col): string
    {
        $s  = $this->setStroke($col, 0.5);
        $s .= "[3 4] 0 d\n";
        $s .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $x1, $y, $x2, $y);
        $s .= "[] 0 d\n";
        return $s;
    }

    /** Solid horizontal line */
    private function solidLine(float $x1, float $y, float $x2, array $col, float $lw = 0.4): string
    {
        $s  = $this->setStroke($col, $lw);
        $s .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $x1, $y, $x2, $y);
        return $s;
    }

    /* ── Layout helpers ── */

    private function sectionTitle(string $label, float $mx, float $cw): string
    {
        $this->y -= 20;
        $s  = $this->rect($mx, $this->y + 2, 2.5, 14, $this->FIRE);
        $s .= $this->text($label, $mx + 8, $this->y + 4, 10, 'B', $this->OFF_WHITE);
        $this->y -= 4;
        $s .= $this->solidLine($mx, $this->y, $mx + $cw, $this->BORDER, 0.4);
        $this->y -= 10;
        return $s;
    }

    private function infoRow(string $label, string $value, float $mx, float $cw, ?array $valCol = null): string
    {
        $valCol = $valCol ?? $this->OFF_WHITE;
        $s  = $this->text($label, $mx + 4, $this->y, 9, '', $this->MUTED);
        $s .= $this->textRight($value, $mx + $cw - 4, $this->y, 9, 'B', $valCol);
        $this->y -= 16;
        return $s;
    }

    private function infoRowDelivery(string $label, string $value, float $mx, float $cw): string
    {
        /* Multi-line capable version for long addresses */
        $s = $this->text($label, $mx + 4, $this->y, 9, '', $this->MUTED);
        $chunks = $this->wrapText($value, 9, $cw * 0.55);
        $topY   = $this->y;
        foreach ($chunks as $i => $chunk) {
            $s .= $this->textRight($chunk, $mx + $cw - 4, $topY - $i * 13, 9, 'B', $this->OFF_WHITE);
        }
        $this->y -= max(16, count($chunks) * 13);
        return $s;
    }

    private function itemsTable(array $items, float $mx, float $cw): string
    {
        $s = '';
        $colW = [$cw * 0.50, $cw * 0.12, $cw * 0.19, $cw * 0.19];

        /* Header row */
        $hdrH = 20;
        $s .= $this->rect($mx, $this->y - $hdrH, $cw, $hdrH, [0.145, 0.145, 0.196]);
        $s .= $this->text('Item',       $mx + 8,                        $this->y - 14, 8.5, 'B', $this->FIRE2);
        $s .= $this->text('Qty',        $mx + $colW[0] + $colW[1]/2 - 8, $this->y - 14, 8.5, 'B', $this->FIRE2);
        $s .= $this->textRight('Unit Price', $mx + $colW[0] + $colW[1] + $colW[2] - 4, $this->y - 14, 8.5, 'B', $this->FIRE2);
        $s .= $this->textRight('Total',      $mx + $cw - 8,              $this->y - 14, 8.5, 'B', $this->FIRE2);
        /* Fire underline */
        $s .= $this->solidLine($mx, $this->y - $hdrH, $mx + $cw, $this->FIRE, 0.6);
        $this->y -= $hdrH;

        /* Data rows */
        $rowH = 20;
        foreach ($items as $i => $it) {
            $rowCol = ($i % 2 === 0) ? $this->DARK_ROW1 : $this->DARK_ROW2;
            $s .= $this->rect($mx, $this->y - $rowH, $cw, $rowH, $rowCol);
            $s .= $this->text($it['name'], $mx + 8, $this->y - 14, 8.5, '', $this->OFF_WHITE);
            $s .= $this->textCentered((string)$it['qty'],
                $mx + $colW[0] + $colW[1] / 2, $this->y - 14, 8.5, '', $this->MUTED);
            $s .= $this->textRight('BDT ' . number_format($it['price'], 2),
                $mx + $colW[0] + $colW[1] + $colW[2] - 4, $this->y - 14, 8.5, '', $this->OFF_WHITE);
            $lineTotal = $it['price'] * $it['qty'];
            $s .= $this->textRight('BDT ' . number_format($lineTotal, 2),
                $mx + $cw - 8, $this->y - 14, 8.5, '', $this->OFF_WHITE);
            /* Row divider */
            $s .= $this->solidLine($mx, $this->y - $rowH, $mx + $cw, $this->BORDER, 0.3);
            $this->y -= $rowH;
        }
        /* Box outline */
        $totalTableH = $hdrH + count($items) * $rowH;
        $s .= $this->rectStroke($mx, $this->y, $cw, $totalTableH, $this->BORDER, 0);
        $this->y -= 14;
        return $s;
    }

    /* ═══════════ PDF primitive helpers ═══════════ */

    private function setFill(array $c): string
    {
        return sprintf("%.3f %.3f %.3f rg\n", $c[0], $c[1], $c[2]);
    }

    private function setStroke(array $c, float $lw = 0.5): string
    {
        return sprintf("%.3f %.3f %.3f RG\n%.2f w\n", $c[0], $c[1], $c[2], $lw);
    }

    private function escapePDF(string $s): string
    {
        // Remove non-ASCII characters that standard PDF fonts can't handle
        $s = preg_replace('/[^\x20-\x7E]/', '', $s);
        $s = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
        return $s;
    }

    /** Rough string width estimate for Helvetica (avg char = 0.55 * fontSize) */
    private function stringWidth(string $s, float $sz): float
    {
        // Remove non-ASCII for width calc
        $s = preg_replace('/[^\x20-\x7E]/', '', $s);
        return strlen($s) * $sz * 0.52;
    }

    /** Word-wrap text to fit within maxWidth */
    private function wrapText(string $text, float $sz, float $maxWidth): array
    {
        // Remove non-ASCII
        $text = preg_replace('/[^\x20-\x7E]/', '', $text);
        $words  = explode(' ', $text);
        $lines  = [];
        $line   = '';
        foreach ($words as $word) {
            $test = $line ? "$line $word" : $word;
            if ($this->stringWidth($test, $sz) <= $maxWidth) {
                $line = $test;
            } else {
                if ($line) $lines[] = $line;
                $line = $word;
            }
        }
        if ($line) $lines[] = $line;
        return $lines ?: [''];
    }

    private function statusColor(string $status): array
    {
        return match (strtolower($status)) {
            'delivered', 'completed' => $this->GREEN_OK,
            'pending', 'processing'  => $this->AMBER,
            default                  => $this->FIRE2,
        };
    }

    /* ═══════════ PDF assembly ═══════════ */

    private function newObj(): int
    {
        $this->objCount++;
        $this->objects[$this->objCount] = '';
        return $this->objCount;
    }

    private function buildPDF(string $stream, int $orderId): string
    {
        $buf = '';

        $header = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $buf   .= $header;

        $offsets = [];

        /* Object 1 — Catalog */
        $offsets[1] = strlen($buf);
        $buf .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

        /* Object 2 — Pages */
        $offsets[2] = strlen($buf);
        $buf .= "2 0 obj\n<< /Type /Pages /Kids [4 0 R] /Count 1 >>\nendobj\n";

        /* Object 3 — Font Helvetica (normal) */
        $offsets[3] = strlen($buf);
        $buf .= "3 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";

        /* Object 5 — Font Helvetica-Bold */
        $offsets[5] = strlen($buf);
        $buf .= "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";

        /* Object 6 — Content stream */
        $streamLen   = strlen($stream);
        $offsets[6]  = strlen($buf);
        $buf .= "6 0 obj\n<< /Length $streamLen >>\nstream\n$stream\nendstream\nendobj\n";

        /* Object 4 — Page */
        $offsets[4] = strlen($buf);
        $buf .= "4 0 obj\n<< /Type /Page /Parent 2 0 R"
            . " /MediaBox [0 0 595.28 841.89]"
            . " /Contents 6 0 R"
            . " /Resources << /Font << /F1 3 0 R /F2 5 0 R >> >> >>\nendobj\n";

        /* Cross-reference table */
        $xrefOffset = strlen($buf);
        $objCount   = 6;
        $buf .= "xref\n0 " . ($objCount + 1) . "\n";
        $buf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $objCount; $i++) {
            $buf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        /* Trailer */
        $title = "TasteKart Receipt - Order #$orderId";
        $buf .= "trailer\n<< /Size " . ($objCount + 1) . " /Root 1 0 R"
            . " /Info << /Title ($title) /Creator (TasteKart) >> >>\n";
        $buf .= "startxref\n$xrefOffset\n%%EOF\n";

        return $buf;
    }
}

/**
 * generate_pdf_receipt(array $data): string
 * Public entry point. Returns raw PDF bytes.
 */
function generate_pdf_receipt(array $data): string
{
    $gen = new ReceiptPDF();
    return $gen->generate($data);
}
