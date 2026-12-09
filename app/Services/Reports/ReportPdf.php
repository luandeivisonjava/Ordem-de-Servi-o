<?php

namespace App\Services\Reports;

use App\Support\ReportSnapshot;
use App\Support\ReportTable;
use App\Support\ReportTemporaryFiles;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ReportPdf
{
    public function download(ReportSnapshot|callable $document, string $filename)
    {
        $captured = null;
        try {
            $captured = $document instanceof ReportSnapshot ? $document : $document();
            $bytes = $this->render($captured);
        } catch (AuthorizationException|ValidationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Report PDF generation failed.', ['exception_type' => $exception::class]);
            $message = 'Não foi possível gerar o PDF. Tente novamente em instantes.';

            return request()->expectsJson() ? response()->json(['message' => $message], 503) : response($message, 503, ['Cache-Control' => 'private, no-store']);
        } finally {
            $captured?->close();
        }

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function render(ReportSnapshot $document): string
    {
        $temporary = ReportTemporaryFiles::create('pdf');
        $directory = $temporary->directory;
        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'fontCache' => $directory, 'tempDir' => $directory, 'chroot' => [$directory, base_path('vendor/dompdf/dompdf/lib/fonts')]]);
        $merged = new PdfAssembler;
        $merged->SetAutoPageBreak(false);
        $merged->AliasNbPages();
        $parts = [];
        $append = function (ReportSnapshot $document, array $rows, bool $summary, array $partCharts) use ($options, $directory, $merged, &$parts) {
            $pdf = new Dompdf($options);
            $pdf->setPaper(count($document->columns) > 8 ? 'A3' : 'A4', count($document->columns) > 5 ? 'landscape' : 'portrait');
            $pdf->loadHtml(view('reports.pdf.document', ['document' => $document, 'rows' => $rows, 'metrics' => $summary ? $document->metrics : [], 'charts' => $partCharts, 'showDetails' => (bool) $rows || $summary])->render(), 'UTF-8');
            $pdf->render();
            $file = tempnam($directory, 'pdf-part-');
            $parts[] = $file;
            file_put_contents($file, $pdf->output());
            unset($pdf);
            gc_collect_cycles();
            $pages = $merged->setSourceFile($file);
            for ($i = 1; $i <= $pages; $i++) {
                $template = $merged->importPage($i);
                $size = $merged->getTemplateSize($template);
                $merged->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $merged->useTemplate($template);
                $merged->stampHeader($document->title);
            }
        };
        try {
            foreach ([$document, ...$document->appendices] as $current) {
                $charts = [];
                $extraCharts = [];
                foreach ($current->charts as $name => $values) {
                    $chunks = array_chunk($values, 100);
                    $charts[$name] = array_shift($chunks) ?? [];
                    foreach ($chunks as $chunk) {
                        $extraCharts[] = [$name => $chunk];
                    }
                }
                $batch = [];
                $characters = 0;
                $first = true;
                foreach ($current->rows() as $row) {
                    $rowCharacters = 0;
                    foreach ($current->columns as $key => $column) {
                        $rowCharacters += mb_strlen(ReportTable::cell($row, $key, $column));
                    }
                    if ($batch && $characters + $rowCharacters > 40000) {
                        $append($current, $batch, $first, $first ? $charts : []);
                        $first = false;
                        $batch = [];
                        $characters = 0;
                    }
                    $batch[] = $row;
                    $characters += $rowCharacters;
                    if (count($batch) >= 100) {
                        $append($current, $batch, $first, $first ? $charts : []);
                        $first = false;
                        $batch = [];
                        $characters = 0;
                    }
                }
                if ($batch || $first) {
                    $append($current, $batch, $first, $first ? $charts : []);
                }
                foreach ($extraCharts as $partCharts) {
                    $append($current, [], false, $partCharts);
                }
            }

            return $merged->Output('S');
        } finally {
            $merged->cleanUp(true);
            unset($append,$merged);
            gc_collect_cycles();
            foreach ($parts as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            $temporary->close();
        }
    }
}
