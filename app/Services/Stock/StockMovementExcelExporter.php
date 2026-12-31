<?php

namespace App\Services\Stock;

use App\Models\ProductVariation;
use App\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use ZipArchive;

class StockMovementExcelExporter
{
    public function build(int $userId, array $shopIds, ?string $type = null, array $filters = []): string
    {
        $query = StockMovement::query()
            ->with([
                'product:id,name,sku,external_item_id',
                'variation:id,name,sku,external_model_id',
                'shop:id,name,marketplace_id',
                'shop.marketplace:id,name,code',
            ])
            ->where('user_id', $userId)
            ->when($shopIds !== [], fn (Builder $q) => $q->whereIn('shop_id', $shopIds), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->when(in_array($type, [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true), fn (Builder $q) => $q->where('type', $type));

        $this->applyFilters($query, $filters);

        $movements = $query->orderBy('occurred_at')->orderBy('id')->limit(10000)->get();

        $sheets = [];
        if ($type === null || $type === StockMovement::TYPE_IN) {
            $sheets[] = [
                'name' => 'BARANG MASUK',
                'title' => 'LAPORAN BARANG MASUK',
                'headers' => ['TANGGAL', 'KODE', 'NAMA BARANG', 'BAGIAN', 'BARANG MASUK', 'NO PESANAN', 'PLATFORM', 'KETERANGAN', 'NAMA TOKO'],
                'widths' => [14, 20, 38, 20, 14, 26, 16, 30, 24],
                'rows' => $movements->where('type', StockMovement::TYPE_IN)->values()->map(fn (StockMovement $movement) => $this->incomingRow($movement))->all(),
                'dateColumns' => [0],
                'integerColumns' => [4],
                'moneyColumns' => [],
            ];
        }
        if ($type === null || $type === StockMovement::TYPE_OUT) {
            $sheets[] = [
                'name' => 'BARANG KELUAR',
                'title' => 'LAPORAN BARANG KELUAR',
                'headers' => ['TANGGAL', 'KODE', 'NAMA BARANG', 'BAGIAN', 'NO PESANAN', 'PLATFORM', 'KETERANGAN', 'NAMA TOKO', 'BARANG KELUAR', 'TOTAL PENJUALAN', 'LABA'],
                'widths' => [14, 20, 38, 20, 26, 16, 30, 24, 14, 18, 16],
                'rows' => $movements->where('type', StockMovement::TYPE_OUT)->values()->map(fn (StockMovement $movement) => $this->outgoingRow($movement))->all(),
                'dateColumns' => [0],
                'integerColumns' => [8],
                'moneyColumns' => [9, 10],
            ];
        }

        return $this->makeWorkbook($sheets);
    }

    public function buildStockList(array $rows): string
    {
        $sheetRows = [];
        foreach (array_values($rows) as $index => $row) {
            $sheetRows[] = [
                $index + 1,
                $row['sku'] ?? '',
                $row['name'] ?? '',
                $row['variation'] ?? '',
                $row['shop'] ?? '',
                (int) ($row['stock'] ?? 0),
                (int) ($row['backorder'] ?? 0),
                (int) ($row['min_stock'] ?? 0),
                (int) ($row['po'] ?? 0),
                ($row['po_in_progress'] ?? false) ? 'Dalam proses' : '-',
                $row['status_label'] ?? '',
                (float) ($row['hpp'] ?? 0),
                (float) ($row['price'] ?? 0),
                (float) ($row['stock'] ?? 0) * (float) ($row['hpp'] ?? 0),
            ];
        }

        return $this->makeWorkbook([[
            'name' => 'DAFTAR STOK',
            'title' => 'LAPORAN REKAP PERSEDIAAN BARANG',
            'headers' => ['NO', 'KODE', 'NAMA BARANG', 'BAGIAN', 'TOKO', 'STOCK', 'BACKORDER', 'STOK MINIMUM', 'STOK PO', 'STATUS PO', 'STATUS', 'HPP', 'HARGA JUAL', 'NILAI STOCK'],
            'widths' => [6, 20, 38, 20, 24, 12, 12, 14, 12, 16, 14, 16, 16, 18],
            'rows' => $sheetRows,
            'dateColumns' => [],
            'integerColumns' => [0, 5, 6, 7, 8],
            'moneyColumns' => [11, 12, 13],
        ]]);
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (($filters['date_from'] ?? null)) {
            $query->whereDate('occurred_at', '>=', $filters['date_from']);
        }
        if (($filters['date_to'] ?? null)) {
            $query->whereDate('occurred_at', '<=', $filters['date_to']);
        }
        if (($filters['category'] ?? null)) {
            $query->where('transaction_category', $filters['category']);
        }
        if (($filters['supplier'] ?? null)) {
            $query->where('supplier_name', $filters['supplier']);
        }
        if (($filters['channel'] ?? null)) {
            $query->where('channel', $filters['channel']);
        }
        if (($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (($filters['user'] ?? 0) > 0) {
            $query->where('user_id', (int) $filters['user']);
        }
        if (($filters['q'] ?? null)) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('reference_no', 'like', $like)
                    ->orWhere('transaction_no', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                    ->orWhereHas('variation', fn (Builder $v) => $v->where('name', 'like', $like)->orWhere('sku', 'like', $like));
            });
        }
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
            $this->platform($movement),
            $movement->note ?? '',
            $movement->shop?->name ?? '',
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
            $this->platform($movement),
            $movement->note ?? '',
            $movement->shop?->name ?? '',
            $quantity,
            round($total, 2),
            round($isSale ? $total - $cost : 0, 2),
        ];
    }

    private function platform(StockMovement $movement): string
    {
        return $movement->channel ?: ($movement->shop?->marketplace?->name ?? '');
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
            $contentTypes .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/tables/table'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.table+xml"/>';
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
            $workbookSheets .= '<sheet name="'.$this->xml($sheet['name']).'" sheetId="'.$sheetNumber.'" r:id="'.$rid.'"/>';
            $workbookRels .= '<Relationship Id="'.$rid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$sheetNumber.'.xml"/>';

            $zip->addFromString('xl/worksheets/sheet'.$sheetNumber.'.xml', $this->sheetXml($sheet));
            $zip->addFromString('xl/worksheets/_rels/sheet'.$sheetNumber.'.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/table" Target="../tables/table'.$sheetNumber.'.xml"/>'
                . '</Relationships>');
            $zip->addFromString('xl/tables/table'.$sheetNumber.'.xml', $this->tableXml($sheet, $sheetNumber));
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

    private function tableXml(array $sheet, int $sheetNumber): string
    {
        $headers = $sheet['headers'];
        $lastCol = $this->columnLetter(max(1, count($headers)));
        $lastRow = count($sheet['rows']) + 2;
        $ref = 'A2:'.$lastCol.$lastRow;

        $columns = '';
        foreach ($headers as $i => $header) {
            $columns .= '<tableColumn id="'.($i + 1).'" name="'.$this->xml((string) $header).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<table xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" id="'.$sheetNumber.'" name="Table'.$sheetNumber.'" displayName="Table'.$sheetNumber.'" ref="'.$ref.'" totalsRowShown="0">'
            . '<autoFilter ref="'.$ref.'"/>'
            . '<tableColumns count="'.count($headers).'">'.$columns.'</tableColumns>'
            . '<tableStyleInfo name="TableStyleLight14" showFirstColumn="0" showLastColumn="0" showRowStripes="1" showColumnStripes="0"/>'
            . '</table>';
    }

    private function sheetXml(array $sheet): string
    {
        $headers = $sheet['headers'];
        $widths = $sheet['widths'] ?? [];
        $rows = $sheet['rows'];
        $integerColumns = $sheet['integerColumns'] ?? [];
        $moneyColumns = $sheet['moneyColumns'] ?? [];
        $title = $sheet['title'] ?? $sheet['name'];
        $lastCol = $this->columnLetter(max(1, count($headers)));
        $lastRow = count($rows) + 2;

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:'.$lastCol.$lastRow.'"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A3" sqref="A3"/></sheetView></sheetViews>';

        if ($widths !== []) {
            $xml .= '<cols>';
            foreach ($widths as $i => $width) {
                $xml .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        $xml .= '<row r="1" ht="30" customHeight="1">';
        for ($i = 1; $i <= count($headers); $i++) {
            $ref = $this->columnLetter($i).'1';
            if ($i === 1) {
                $xml .= '<c r="'.$ref.'" s="3" t="inlineStr"><is><t>'.$this->xml($title).'</t></is></c>';
            } else {
                $xml .= '<c r="'.$ref.'" s="3"/>';
            }
        }
        $xml .= '</row>';

        $xml .= '<row r="2">';
        foreach ($headers as $i => $header) {
            $ref = $this->columnLetter($i + 1).'2';
            $xml .= '<c r="'.$ref.'" s="1" t="inlineStr"><is><t>'.$this->xml((string) $header).'</t></is></c>';
        }
        $xml .= '</row>';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 3;
            $xml .= '<row r="'.$excelRow.'">';
            foreach (array_values($row) as $i => $value) {
                $ref = $this->columnLetter($i + 1).$excelRow;
                if ($value instanceof CarbonInterface) {
                    $xml .= '<c r="'.$ref.'" s="2"><v>'.$this->excelDate($value).'</v></c>';
                } elseif (is_int($value) || is_float($value)) {
                    $style = in_array($i, $moneyColumns, true) ? ' s="4"' : (in_array($i, $integerColumns, true) ? ' s="5"' : '');
                    $xml .= '<c r="'.$ref.'"'.$style.'><v>'.$value.'</v></c>';
                } else {
                    $text = (string) ($value ?? '');
                    if ($text !== '') {
                        $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml($text).'</t></is></c>';
                    }
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData>';
        $xml .= '<mergeCells count="1"><mergeCell ref="A1:'.$lastCol.'1"/></mergeCells>';
        $xml .= '<tableParts count="1"><tablePart r:id="rId1"/></tableParts>';
        $xml .= '</worksheet>';

        return $xml;
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3">'
            . '<numFmt numFmtId="164" formatCode="dd/mm/yyyy"/>'
            . '<numFmt numFmtId="165" formatCode="&quot;Rp&quot;#,##0"/>'
            . '<numFmt numFmtId="166" formatCode="#,##0"/>'
            . '</numFmts>'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFF00"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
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
