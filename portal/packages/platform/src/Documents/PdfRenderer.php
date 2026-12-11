<?php

namespace HighEpsilon\Platform\Documents;

use Illuminate\Support\Facades\Storage;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;

/**
 * One canonical rendering profile for preview, page counts, signature placement and final output.
 * A4 portrait, fixed margins, FreeSerif with OpenType shaping for Devanagari and Latin text.
 */
final class PdfRenderer
{
    public const PROFILE = 'mpdf8-a4-portrait-freeserif-v1';

    public const PAGE_WIDTH_MM = 210.0;

    public const PAGE_HEIGHT_MM = 297.0;

    private static function engine(): Mpdf
    {
        $temp = storage_path('framework/mpdf');
        if (! is_dir($temp)) {
            mkdir($temp, 0775, true);
        }
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'P', 'margin_left' => 20, 'margin_right' => 20, 'margin_top' => 22,
            'margin_bottom' => 24, 'margin_header' => 8, 'margin_footer' => 10, 'default_font' => 'freeserif', 'default_font_size' => 12,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'tempDir' => $temp]);
        $pdf->SetCreator('HighEpsilon');
        $pdf->shrink_tables_to_fit = 1;

        return $pdf;
    }

    /**
     * @param  array{title:string,html:string,footer:string,watermark:?string}  $document
     * @return array{bytes:string,pages:int}
     */
    public static function render(array $document): array
    {
        $pdf = self::engine();
        $pdf->SetTitle($document['title']);
        if ($document['watermark']) {
            $pdf->SetWatermarkText($document['watermark'], 0.08);
            $pdf->showWatermarkText = true;
        }
        $footer = htmlspecialchars($document['footer'], ENT_QUOTES, 'UTF-8');
        $pdf->SetHTMLFooter('<div style="font-size:8pt;color:#555;border-top:0.2mm solid #999;padding-top:1mm">'.$footer.' — page {PAGENO} of {nbpg}</div>');
        $css = 'body{font-family:freeserif;line-height:1.45} h1{font-size:16pt;text-align:center;margin:0 0 4mm} h2{font-size:14pt} h3{font-size:12.5pt}'
            .' p{margin:0 0 3mm;text-align:justify} .missing{color:#a00;font-weight:bold} blockquote{margin-left:8mm}';
        $pdf->WriteHTML($css, HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML('<h1>'.htmlspecialchars($document['title'], ENT_QUOTES, 'UTF-8').'</h1>'.$document['html'], HTMLParserMode::HTML_BODY);
        $pages = count($pdf->pages);

        return ['bytes' => $pdf->Output('', 'S'), 'pages' => $pages];
    }

    /**
     * Stamps confirmed signature images onto an already rendered PDF without changing its pagination.
     *
     * @param  list<array{page:int,x:float,y:float,w:float}>  $placements  canonical millimetre coordinates
     */
    public static function stamp(string $pdfBytes, string $signaturePath, int $imageWidth, int $imageHeight, array $placements, ?string $watermark = null): string
    {
        $source = tempnam(storage_path('framework/mpdf'), 'src');
        file_put_contents($source, $pdfBytes);
        try {
            $pdf = self::engine();
            $pdf->SetHTMLFooter('');
            if ($watermark) {
                $pdf->SetWatermarkText($watermark, 0.08);
                $pdf->showWatermarkText = true;
            }
            $count = $pdf->setSourceFile($source);
            $byPage = collect($placements)->groupBy('page');
            for ($page = 1; $page <= $count; $page++) {
                $pdf->AddPage();
                $pdf->useTemplate($pdf->importPage($page), 0, 0, self::PAGE_WIDTH_MM, self::PAGE_HEIGHT_MM);
                foreach ($byPage->get($page, []) as $place) {
                    $height = $place['w'] * $imageHeight / max(1, $imageWidth);
                    $pdf->Image(Storage::disk('local')->path($signaturePath), $place['x'], $place['y'], $place['w'], $height, 'png');
                }
            }

            return $pdf->Output('', 'S');
        } finally {
            @unlink($source);
        }
    }

    /** Placement must sit fully on the page. */
    public static function placementProblems(array $placements, int $pages, int $imageWidth, int $imageHeight): array
    {
        $problems = [];
        foreach ($placements as $place) {
            $height = $place['w'] * $imageHeight / max(1, $imageWidth);
            if ($place['page'] < 1 || $place['page'] > $pages) {
                $problems[] = "Page {$place['page']} does not exist.";
            } elseif ($place['x'] < 0 || $place['y'] < 0 || $place['x'] + $place['w'] > self::PAGE_WIDTH_MM || $place['y'] + $height > self::PAGE_HEIGHT_MM) {
                $problems[] = "The signature on page {$place['page']} extends outside the page.";
            }
        }

        return array_values(array_unique($problems));
    }
}
