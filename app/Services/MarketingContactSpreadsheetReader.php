<?php

namespace App\Services;

use Generator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class MarketingContactSpreadsheetReader
{
    private const CHUNK_SIZE = 500;

    /**
     * @return list<string>
     */
    public function headers(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);

        if ($reader instanceof Csv) {
            $reader->setDelimiter($this->detectCsvDelimiter($path));
        }

        if (! $reader instanceof Csv) {
            $reader->setReadFilter(new SpreadsheetChunkReadFilter(1, 1));
        }

        $sheet = $reader->load($path)->getActiveSheet();
        $headers = $sheet->toArray(null, true, true, false)[0] ?? [];

        return array_values(array_map(
            fn (mixed $header): string => trim((string) $header, " \t\n\r\0\x0B\xEF\xBB\xBF"),
            $headers,
        ));
    }

    /**
     * @return Generator<int, array{row_number:int, values:array<string, mixed>}>
     */
    public function rows(string $path): Generator
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);

        if ($reader instanceof Csv) {
            $reader->setDelimiter($this->detectCsvDelimiter($path));
            yield from $this->csvRows($path, $reader);

            return;
        }

        $reader->setReadFilter(new SpreadsheetChunkReadFilter(1, 1));
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $this->normalizeHeaders($sheet->toArray(null, true, true, false)[0] ?? []);
        $rowCount = $reader->listWorksheetInfo($path)[0]['totalRows'] ?? 0;
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        for ($start = 2; $start <= $rowCount; $start += self::CHUNK_SIZE) {
            $end = min($start + self::CHUNK_SIZE - 1, $rowCount);
            $reader->setReadFilter(new SpreadsheetChunkReadFilter($start, $end));
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getActiveSheet();

            for ($rowNumber = $start; $rowNumber <= $end; $rowNumber++) {
                $row = $sheet->rangeToArray("A{$rowNumber}:{$sheet->getHighestColumn()}{$rowNumber}", null, true, false)[0] ?? [];
                if ($this->isEmptyRow($row)) {
                    continue;
                }

                yield [
                    'row_number' => $rowNumber,
                    'values' => $this->combineValues($headers, $row),
                ];
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }
    }

    /**
     * @return Generator<int, array{row_number:int, values:array<string, mixed>}>
     */
    private function csvRows(string $path, Csv $reader): Generator
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('The uploaded spreadsheet could not be opened.');
        }

        try {
            $headers = $this->normalizeHeaders(fgetcsv($handle, separator: $reader->getDelimiter()) ?: []);
            $rowNumber = 1;
            while (($row = fgetcsv($handle, separator: $reader->getDelimiter())) !== false) {
                $rowNumber++;
                if ($this->isEmptyRow($row)) {
                    continue;
                }

                yield [
                    'row_number' => $rowNumber,
                    'values' => $this->combineValues($headers, $row),
                ];
            }
        } finally {
            fclose($handle);
        }
    }

    private function detectCsvDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('The uploaded spreadsheet could not be opened.');
        }

        try {
            $line = (string) fgets($handle);
        } finally {
            fclose($handle);
        }

        $counts = array_map(fn (string $delimiter): int => substr_count($line, $delimiter), [',', ';', "\t"]);
        $delimiters = [',', ';', "\t"];

        return $delimiters[array_search(max($counts), $counts, true)] ?? ',';
    }

    /**
     * @param  array<int, mixed>  $headers
     * @return list<string>
     */
    private function normalizeHeaders(array $headers): array
    {
        return array_values(array_map(
            fn (mixed $header): string => trim((string) $header, " \t\n\r\0\x0B\xEF\xBB\xBF"),
            $headers,
        ));
    }

    /**
     * @param  list<string>  $headers
     * @param  array<int, mixed>  $row
     * @return array<string, mixed>
     */
    private function combineValues(array $headers, array $row): array
    {
        $values = [];
        foreach ($headers as $index => $header) {
            if ($header !== '') {
                $values[$header] = $row[$index] ?? null;
            }
        }

        return $values;
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}

class SpreadsheetChunkReadFilter implements IReadFilter
{
    public function __construct(
        private readonly int $startRow,
        private readonly int $endRow,
    ) {}

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        return $row >= $this->startRow && $row <= $this->endRow;
    }
}
