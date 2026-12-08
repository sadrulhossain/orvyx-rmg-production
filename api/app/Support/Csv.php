<?php

namespace App\Support;

use App\Csv\CsvSheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export and import. An import is all or nothing: every row is checked with the form's rules, and one bad row
 * rolls the whole file back. Cells that a spreadsheet would run as a formula are exported with a leading apostrophe.
 */
final class Csv
{
    private const MAX_ROWS = 5000;

    private const MAX_REPORTED = 50;

    private const FORMULA = '/^[=+\-@\t\r]/';

    public static function export(CsvSheet $sheet): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheet): void {
            $out = fopen('php://output', 'w');
            // The byte order mark makes Excel read the file as UTF-8.
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $sheet->columns(), escape: '');

            foreach ($sheet->query()->lazyById(500) as $model) {
                fputcsv($out, array_map(self::guard(...), $sheet->export($model)), escape: '');
            }

            fclose($out);
        }, $sheet->name().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A table that is already built, such as a report.
     *
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function table(string $name, array $columns, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $columns, escape: '');

            foreach ($rows as $row) {
                // A negative number is a number, not a formula.
                fputcsv($out, array_map(fn ($cell) => is_numeric($cell) ? $cell : self::guard($cell), $row), escape: '');
            }

            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{created: int, updated: int} */
    public static function import(CsvSheet $sheet, UploadedFile $file): array
    {
        $rows = self::read($sheet, $file);

        return DB::transaction(function () use ($sheet, $rows): array {
            $counts = ['created' => 0, 'updated' => 0];
            $errors = [];
            $seen = [];

            foreach ($rows as $line => $row) {
                if (count($errors) >= self::MAX_REPORTED) {
                    break;
                }

                $attributes = $sheet->attributes($row);
                $code = (string) ($attributes['code'] ?? '');

                if ($code !== '' && isset($seen[$code])) {
                    $errors["row {$line}"] = ["code \"{$code}\" is also on row {$seen[$code]}."];

                    continue;
                }

                $seen[$code] = $line;
                $existing = $code === '' ? null : $sheet->query()->where('code', $code)->first();
                $rules = $sheet->rules($existing);

                if ($existing !== null) {
                    $rules = array_map(fn (array $r) => ['sometimes', ...$r], $rules);
                }

                $validator = Validator::make($attributes, $rules, $sheet->messages());

                if ($validator->fails()) {
                    $errors["row {$line}"] = $validator->errors()->all();

                    continue;
                }

                if ($existing === null) {
                    $sheet->query()->getModel()->newQuery()->create($validator->validated());
                    $counts['created']++;
                } else {
                    $existing->fill($validator->validated());
                    $counts['updated'] += $existing->isDirty() ? 1 : 0;
                    $existing->save();
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            return $counts;
        });
    }

    /** @return array<int, array<string, string>> file line => column => cell */
    private static function read(CsvSheet $sheet, UploadedFile $file): array
    {
        $contents = (string) $file->get();

        if (str_starts_with($contents, "\u{FEFF}")) {
            $contents = substr($contents, 3);
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            self::fail('Save the file as "CSV UTF-8" and try again.');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $header = array_map(fn ($c) => strtolower(trim((string) $c)), fgetcsv($stream, escape: '') ?: []);
        $unknown = array_diff($header, $sheet->columns());

        if (! in_array('code', $header, true) || $unknown !== [] || count($header) !== count(array_unique($header))) {
            self::fail('The first row must name the columns, including "code". Allowed: '.implode(', ', $sheet->columns()).'.');
        }

        $rows = [];

        for ($line = 2; ($cells = fgetcsv($stream, escape: '')) !== false; $line++) {
            $cells = array_map(fn ($c) => self::unguard(trim((string) $c)), $cells);

            if (implode('', $cells) === '') {
                continue;
            }

            if (count($cells) !== count($header)) {
                self::fail("Row {$line} does not have ".count($header).' columns.');
            }

            $rows[$line] = array_combine($header, $cells);

            if (count($rows) > self::MAX_ROWS) {
                self::fail('A file can hold at most '.self::MAX_ROWS.' rows.');
            }
        }

        fclose($stream);

        if ($rows === []) {
            self::fail('The file has no rows.');
        }

        return $rows;
    }

    private static function guard(string|int|null $value): string
    {
        $value = (string) $value;

        return preg_match(self::FORMULA, $value) === 1 && ! is_numeric($value) ? "'".$value : $value;
    }

    private static function unguard(string $value): string
    {
        return str_starts_with($value, "'") && preg_match(self::FORMULA, substr($value, 1)) === 1 ? substr($value, 1) : $value;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
