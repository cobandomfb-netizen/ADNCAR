<?php
/**
 * ADNCAR - Generador PDF "Orden de Servicio" sin dependencias externas.
 * PHP puro + GD (logo, opcional) + iconv (acentos). A4 = 595 x 842 pt.
 */
declare(strict_types=1);

/** UTF-8 -> CP1252 (evita mojibake con acentos). */
function adncar_pdf_utf8($s): string
{
    $s = (string)$s;
    if (function_exists('iconv')) {
        return @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s) ?: $s;
    }
    return @mb_convert_encoding($s, 'CP1252', 'UTF-8');
}

/** Escapa una cadena para un string literal de PDF. */
function adncar_pdf_str(string $s): string
{
    return strtr($s, ["\\" => "\\\\", '(' => '\\(', ')' => '\\)']);
}

/** Ancho aproximado de un texto en Helvetica (pt). */
function adncar_pdf_width(string $s, float $size): float
{
    $w = 0.0;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $o = ord($s[$i]);
        if ($o >= 128) {
            $w += 0.62;
        } elseif (strpos('mMB@Q&%#$0', $s[$i]) !== false) {
            $w += 0.70;
        } elseif (strpos('il.,:;|!j\'`', $s[$i]) !== false) {
            $w += 0.30;
        } else {
            $w += 0.50;
        }
    }
    return $w * $size;
}

/** Parte un texto en líneas de ancho máximo (pt). */
function adncar_pdf_wrap(string $s, float $size, float $maxWidth): array
{
    $out = [];
    foreach (explode("\n", $s) as $raw) {
        $p = trim($raw);
        if ($p === '') { $out[] = ''; continue; }
        $words = explode(' ', $p);
        $cur = '';
        foreach ($words as $w2) {
            $probe = $cur === '' ? $w2 : $cur . ' ' . $w2;
            if ($cur === '' || adncar_pdf_width($probe, $size) <= $maxWidth) {
                $cur = $probe;
            } else {
                $out[] = $cur;
                $cur = $w2;
            }
        }
        $out[] = $cur;
    }
    return $out;
}

/** Logo redimensionado a JPEG binario (o null). */
function adncar_pdf_logo_jpeg(): ?array
{
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }
    $bin = adncar_logo_binary();
    if (!$bin || empty($bin['data'])) {
        return null;
    }
    $src = @imagecreatefromstring($bin['data']);
    if (!$src) {
        return null;
    }
    $wpx = imagesx($src);
    $hpx = imagesy($src);
    $tw = 260;
    $th = (int)max(1, round($hpx * ($tw / max(1, $wpx))));
    $img = imagecreatetruecolor($tw, $th);
    imagealphablending($img, false);
    $white = imagecolorallocate($img, 255, 255, 255);
    imagefilledrectangle($img, 0, 0, $tw, $th, $white);
    imagecopyresampled($img, $src, 0, 0, 0, 0, $tw, $th, $wpx, $hpx);
    ob_start();
    imagejpeg($img, null, 90);
    $data = (string)ob_get_clean();
    imagedestroy($img);
    imagedestroy($src);
    return ['data' => $data, 'w' => $tw, 'h' => $th];
}

/** Construye y devuelve los bytes del PDF de una visita. */
function adncar_pdf_visita(array $visita, array $veh, array $cli): string
{
    $W = 595.0;
    $H = 841.89;
    $M = 42.0;
    $contentW = $W - 2 * $M;
    $bandH = 112.0;

    $blueFill  = "0.15 0.39 0.91 rg";
    $grayFill  = "0.955 0.968 0.992 rg";
    $slateText = "0.35 0.40 0.50 rg";
    $blackText = "0 0 0 rg";
    $whiteText = "1 1 1 rg";

    $logo = adncar_pdf_logo_jpeg();
    $biz  = adncar_business();

    $appName   = adncar_pdf_utf8(adncar_business_name());
    $subtitle  = adncar_pdf_utf8('Orden de Servicio');
    $contactParts = [];
    if (!empty(trim((string)($biz['direccion'] ?? '')))) {
        $contactParts[] = trim((string)$biz['direccion']);
    }
    if (!empty(trim((string)($biz['telefono'] ?? '')))) {
        $contactParts[] = 'Tel: ' . trim((string)$biz['telefono']);
    }
    $contactLine = adncar_pdf_utf8(implode('  |  ', $contactParts));

    $visitaNo  = 'Visita #' . (int)($visita['id'] ?? 0);
    $fechaTxt  = adncar_pdf_utf8(date('d/m/Y', strtotime((string)$visita['fecha'])));
    $cliNombre = adncar_pdf_utf8($cli['nombre'] ?? '—');
    $cliDoc    = adncar_pdf_utf8(('' !== ($cli['documento'] ?? '')) ? 'Doc: ' . $cli['documento'] : '');
    $cliTel    = adncar_pdf_utf8(('' !== ($cli['telefono'] ?? '')) ? 'Tel: ' . $cli['telefono'] : '');
    $vehLine   = adncar_pdf_utf8(trim((($veh['marca'] ?? '') . ' ' . ($veh['modelo'] ?? ''))));
    $vehPlaca  = adncar_pdf_utf8('Placa: ' . ($veh['placa'] ?? '—'));
    $vehKm     = adncar_pdf_utf8('Km: ' . number_format((int)($visita['kilometraje'] ?? 0), 0, '.', ','));
    $atencion  = adncar_pdf_utf8($visita['atencion'] ?? '');
    $recs      = adncar_pdf_utf8($visita['recomendaciones'] ?? '');
    $monto     = adncar_pdf_utf8(adncar_money($visita['monto'] ?? 0));

    $c = '';

    // ---- franja de cabecera ----
    $c .= "$blueFill\n" . sprintf("0 %.2f %.2f %.2f re f\n", $H - $bandH, $W, $bandH) . "$blackText\n";

    $startX = $M;
    if ($logo) {
        $logH = 40.0;
        $logW = $logH * ($logo['w'] / $logo['h']);
        $c .= "q\n" . sprintf("%.2f 0 0 %.2f %.2f %.2f cm\n", $logW, $logH, $M, $H - 34 - $logH) . "/Im0 Do\nQ\n";
        $startX = $M + $logW + 16;
    }

    $c .= "$whiteText\n";
    $c .= sprintf("BT /F2 15 Tf %.2f %.2f Td (%s) Tj ET\n", $startX, $H - 42, adncar_pdf_str($appName));
    $c .= sprintf("BT /F1 9.5 Tf %.2f %.2f Td (%s) Tj ET\n", $startX, $H - 58, adncar_pdf_str($subtitle));
    if ($contactLine !== '') {
        $maxContactW = max(120.0, ($W - $M - 105) - $startX);
        $contactY = $H - 74;
        foreach (array_slice(adncar_pdf_wrap($contactLine, 8.5, $maxContactW), 0, 2) as $cl) {
            $c .= sprintf("BT /F1 8.5 Tf %.2f %.2f Td (%s) Tj ET\n", $startX, $contactY, adncar_pdf_str($cl));
            $contactY -= 11;
        }
    }
    $c .= sprintf("BT /F2 13 Tf %.2f %.2f Td (%s) Tj ET\n", $W - $M - adncar_pdf_width($visitaNo, 13), $H - 42, adncar_pdf_str($visitaNo));
    $c .= sprintf("BT /F1 10 Tf %.2f %.2f Td (%s) Tj ET\n", $W - $M - adncar_pdf_width($fechaTxt, 10), $H - 58, adncar_pdf_str($fechaTxt));
    $c .= "$blackText\n";

    // ---- bloques de información (3 columnas) ----
    $boxW = ($W - 2 * $M - 2 * 10) / 3;
    $boxH = 86.0;
    $boxBot = $H - $bandH - 40 - $boxH; // bottom
    $boxTop = $boxBot + $boxH;
    $boxes = [
        ['label' => adncar_pdf_utf8('Cliente'),       'value' => $cliNombre, 'sub' => trim(implode('   ', array_filter([$cliDoc, $cliTel]))), 'sub2' => '', 'emph' => false],
        ['label' => adncar_pdf_utf8('Vehículo'),      'value' => $vehLine,   'sub' => $vehPlaca, 'sub2' => $vehKm, 'emph' => false],
        ['label' => adncar_pdf_utf8('Monto cobrado'), 'value' => $monto,     'sub' => '', 'sub2' => '', 'emph' => true],
    ];
    $bx = $M;
    foreach ($boxes as $box) {
        $c .= "$grayFill\n" . sprintf("%.2f %.2f %.2f %.2f re f\n", $bx, $boxBot, $boxW, $boxH) . "$blackText\n";
        $c .= "0.85 0.88 0.95 RG\n" . sprintf("%.2f %.2f %.2f %.2f re S\n", $bx, $boxBot, $boxW, $boxH) . "0 0 0 RG\n";
        // label (tope del bloque)
        $c .= "$slateText\n" . sprintf("BT /F1 8.5 Tf %.2f %.2f Td (%s) Tj ET\n", $bx + 12, $boxTop - 16, adncar_pdf_str($box['label'])) . "$blackText\n";
        // valor
        $valSize = $box['emph'] ? 13 : 12;
        $c .= sprintf("BT /F2 %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $valSize, $bx + 12, $boxTop - 38, adncar_pdf_str($box['value']));
        if ($box['sub'] !== '') {
            $c .= "$slateText\n" . sprintf("BT /F1 9 Tf %.2f %.2f Td (%s) Tj ET\n", $bx + 12, $boxTop - 58, adncar_pdf_str($box['sub'])) . "$blackText\n";
        }
        if ($box['sub2'] !== '') {
            $c .= "$slateText\n" . sprintf("BT /F1 9 Tf %.2f %.2f Td (%s) Tj ET\n", $bx + 12, $boxTop - 72, adncar_pdf_str($box['sub2'])) . "$blackText\n";
        }
        $bx += $boxW + 10;
    }
    $c .= "0 0 0 RG\n";

    // ---- texto libre (atención / recomendaciones) ----
    $cursorY = $boxBot - 26;

    $c .= "$slateText\n" . sprintf("BT /F1 9 Tf %.2f %.2f Td (%s) Tj ET\n", $M, $cursorY, adncar_pdf_str(adncar_pdf_utf8('Atención'))) . "$blackText\n";
    $cursorY -= 18;
    foreach (adncar_pdf_wrap($atencion, 11, $contentW) as $line) {
        $c .= sprintf("BT /F1 11 Tf %.2f %.2f Td (%s) Tj ET\n", $M, $cursorY, adncar_pdf_str($line));
        $cursorY -= 15;
    }
    $cursorY -= 14;

    $c .= "$slateText\n" . sprintf("BT /F1 9 Tf %.2f %.2f Td (Recomendaciones) Tj ET\n", $M, $cursorY) . "$blackText\n";
    $cursorY -= 18;
    foreach (adncar_pdf_wrap($recs, 11, $contentW) as $line) {
        $c .= sprintf("BT /F1 11 Tf %.2f %.2f Td (%s) Tj ET\n", $M, $cursorY, adncar_pdf_str($line));
        $cursorY -= 15;
    }

    // ---- firmas (garantiza que quede dentro, con mínimo) ----
    $signY = max($cursorY - 60, 120.0);
    $c .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $M, $signY, $M + 200, $signY);
    $c .= sprintf("BT /F1 9 Tf %.2f %.2f Td (Firma del cliente) Tj ET\n", $M, $signY - 14);
    $right = $W - $M - 200;
    $c .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $right, $signY, $W - $M, $signY);
    $c .= sprintf("BT /F1 9 Tf %.2f %.2f Td (Firma del taller) Tj ET\n", $right, $signY - 14);

    // ============ ensamblar ============
    $imgObj = $logo ? 7 : null;
    $objs = [];
    $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objs[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $resIm = $logo ? " /XObject << /Im0 {$imgObj} 0 R >>" : "";
    $objs[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$W} {$H}] "
        . "/Resources << /Font << /F1 6 0 R /F2 5 0 R >>{$resIm} >> /Contents 4 0 R >>";
    $objs[4] = "<< /Length " . strlen($c) . " >>\nstream\n{$c}\nendstream";
    $objs[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
    $objs[6] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
    if ($logo) {
        $objs[7] = "<< /Type /XObject /Subtype /Image /Width {$logo['w']} /Height {$logo['h']} "
            . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($logo['data']) . " >>\n"
            . "stream\n" . $logo['data'] . "\nendstream";
    }
    ksort($objs);

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objs as $n => $body) {
        $offsets[$n] = strlen($pdf);
        $pdf .= $n . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $count = count($objs) + 1;
    $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
    foreach ($objs as $n => $body) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$n]);
    }
    $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

    return $pdf;
}