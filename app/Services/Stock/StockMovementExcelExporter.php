<?php

namespace App\Services\Stock;

use App\Models\ProductVariation;
use App\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use ZipArchive;

class StockMovementExcelExporter
{
    public function build(int $userId, array $shopIds, ?string $type = null): string
    {
        $query = StockMovement::query()
            ->with([
                'product:id,name,sku,external_item_id',
                'variation:id,name,sku,external_model_id',
            ])
            ->where('user_id', $userId)
            ->when($shopIds !== [], fn (Builder $q) => $q->whereIn('shop_id', $shopIds), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->when(in_array($type, [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true), fn (Builder $q) => $q->where('type', $type))
            ->orderBy('occurred_at')
            ->orderBy('id');

        $movements = $query->limit(10000)->get();

        $sheets = [];
        if ($type === null || $type === StockMovement::TYPE_IN) {
            $sheets[] = [
                'name' => 'BARANG MASUK',
                'headers' => ['TANGGAL', 'KODE', 'NAMA BARANG', 'BAGIAN', 'BARANG MASUK', 'NO PESANAN'],
                'widths' => [14, 20, 38, 20, 14, 26],
                'rows' => $movements
                    ->where('type', StockMovement::TYPE_IN)
                    ->values()
                    ->map(fn (StockMovement $movement) => $this->incomingRow($movement))
                    ->all(),
                'dateColumns' => [0],
            ];
        }
        if ($type === null || $type === StockMovement::TYPE_OUT) {
            $sheets[] = [
                'name' => 'BARANG KELUAR',
                'headers' => ['TANGGAL', 'KODE', 'NAMA BARANG', 'BAGIAN', 'NO PESANAN', 'BARANG KELUAR', 'TOTAL PENJUALAN', 'LABA'],
                'widths' => [14, 20, 38, 20, 26, 14, 18, 16],
                'rows' => $movements
                    ->where('type', StockMovement::TYPE_OUT)
                    ->values()
                    ->map(fn (StockMovement $movement) => $this->outgoingRow($movement))
                    ->all(),
                'dateColumns' => [0],
            ];
        }

        return $this->makeWorkbook($sheets);
    }

    private function incomingRow(StockMovement $movement): array
    {
        $product = $movement->product;
        $variation = $movement->variation;

        return [
            $movement->occurred_at,
            $variation?->sku ?: ($product?->sku ?: ''),
            $product?->name ?? 'Produk',
            $this->variationLabel($variation),
            (int) $movement->quantity,
            $movement->purchase_order_no ?: ($movement->reference_no ?: ''),
        ];
    }

    private function outgoingRow(StockMovement $movement): array
    {
        $product = $movement->product;
        $variation = $movement->variation;
        $quantity = (int) $movement->quantity;
        $total = (float) $movement->total_amount;
        $cost = (float) $movement->unit_cost * $quantity;
        $isSale = in_array($movement->transaction_category, ['sale_manual', 'marketplace_order'], true);

        return [
            $movement->occurred_at,
            $variation?->sku ?: ($product?->sku ?: ''),
            $product?->name ?? 'Produk',
            $this->variationLabel($variation),
            $movement->reference_no ?: '',
            $quantity,
            round($total, 2),
            round($isSale ? $total - $cost : 0, 2),
        ];
    }

    private function variationLabel(?ProductVariation $variation): string
    {
        if (! $variation) {
            return 'Utama';
        }

        if ($variation->isDefault() || strtolower((string) $variation->name) === 'default') {
            return 'Utama';
        }

        return $variation->name ?: 'Varian';
    }

    private function makeWorkbook(array $sheets): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'stock-xlsx-');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);

        $sheetCount = max(1, count($sheets));
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $contentTypes .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $contentTypes .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');

        $workbookSheets = '';
        $workbookRels = '';
        $stylesRid = $sheetCount + 1;
        foreach ($sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $rid = 'rId'.$sheetNumber;
            $escapedName = $this->xml($sheet['name']);
            $workbookSheets .= '<sheet name="'.$escapedName.'" sheetId="'.$sheetNumber.'" r:id="'.$rid.'"/>';
            $workbookRels .= '<Relationship Id="'.$rid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$sheetNumber.'.xml"/>';
            $zip->addFromString('xl/worksheets/sheet'.$sheetNumber.'.xml', $this->sheetXml($sheet));
        }
        $workbookRels .= '<Relationship Id="rId'.$stylesRid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'.$workbookSheets.'</sheets></workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$workbookRels.'</Relationships>');

        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->close();

        $contents = file_get_contents($tmp);
        @unlink($tmp);

        return $contents ?: '';
    }

    private function sheetXml(array $sheet): string
    {
        $headers = $sheet['headers'];
        $widths = $sheet['widths'] ?? [];
        $rows = $sheet['rows'];
        $dateColumns = $sheet['dateColumns'] ?? [];

        $lastCol = $this->columnLetter(max(1, count($headers)));
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:'.$lastCol.(count($rows) + 1).'"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>';

        if ($widths !== []) {
            $xml .= '<cols>';
            foreach ($widths as $i => $width) {
                $xml .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';

        $xml .= '<row r="1">';
        foreach ($headers as $i => $header) {
            $ref = $this->columnLetter($i + 1).'1';
            $xml .= '<c r="'.$ref.'" s="1" t="inlineStr"><is><t>'.$this->xml((string) $header).'</t></is></c>';
        }
        $xml .= '</row>';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 2;
            $xml .= '<row r="'.$excelRow.'">';
            foreach (array_values($row) as $i => $value) {
                $ref = $this->columnLetter($i + 1).$excelRow;
                if ($value instanceof CarbonInterface) {
                    $serial = $this->excelDate($value);
                    $xml .= '<c r="'.$ref.'" s="2"><v>'.$serial.'</v></c>';
                } elseif (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$ref.'"><v>'.$value.'</v></c>';
                } else {
                    $text = (string) ($value ?? '');
                    if ($text !== '') {
                        $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml($text).'</t></is></c>';
                    }
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function excelDate(CarbonInterface $date): float
    {
        $utc = $date->copy()->startOfDay()->setTimezone('UTC');

        return (int) floor($utc->getTimestamp() / 86400) + 25569;
    }

    private function columnLetter(int $number): string
    {
        $letter = '';
        while ($number > 0) {
            $mod = ($number - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $number = intdiv($number - 1, 26);
        }

        return $letter;
    }

    private function xml(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
