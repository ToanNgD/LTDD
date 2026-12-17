<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;

class MenuFileImportService
{
    public function parse(UploadedFile $file): array
    {
        if (strtolower($file->getClientOriginalExtension()) === 'xlsx') {
            return $this->parseExcel($file);
        }
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Không đọc được tệp thực đơn.']);
        }
        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                throw ValidationException::withMessages(['file' => 'Tệp thực đơn trống.']);
            }
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            rewind($handle);
            $headers = fgetcsv($handle, null, $delimiter, '"', '');
            $headers = array_map(fn ($value) => trim(ltrim((string) $value, "\xEF\xBB\xBF")), $headers ?: []);
            // Tệp mẫu cũ còn cột chi_phi: vẫn đọc được nhưng bỏ qua cột này (thực đơn không còn chi phí dự kiến).
            $headerCount = count($headers);
            if (count(array_unique($headers)) !== $headerCount || array_diff(['ngay', 'mon_an', 'ghi_chu'], $headers) !== []
                || array_diff($headers, ['ngay', 'mon_an', 'ghi_chu', 'chi_phi']) !== []) {
                throw ValidationException::withMessages(['file' => 'Tiêu đề phải gồm ngay, mon_an, ghi_chu. Hãy dùng tệp mẫu CSV UTF-8.']);
            }
            $menus = [];
            $line = 1;
            while (($values = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                $line++;
                if (count(array_filter($values, fn ($value) => filled($value))) === 0) {
                    continue;
                }
                if (count($menus) >= 31 || count($values) !== $headerCount) {
                    throw ValidationException::withMessages(['file' => "Dòng {$line} không đúng {$headerCount} cột hoặc tệp vượt quá 31 ngày."]);
                }
                foreach ($values as $value) {
                    if (! mb_check_encoding((string) $value, 'UTF-8')) {
                        throw ValidationException::withMessages(['file' => 'Hãy lưu tệp dưới dạng CSV UTF-8 để giữ đúng tiếng Việt.']);
                    }
                }
                $row = array_combine($headers, array_map(fn ($value) => trim((string) $value), $values));
                $menus[] = ['menu_date' => $this->normalizeDate($row['ngay']), 'dishes' => $row['mon_an'], 'kitchen_notes' => $row['ghi_chu']];
            }

            return $menus;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Excel tiếng Việt thường lưu lại ngày của tệp mẫu thành dd/mm/yyyy; đọc được cả hai cách viết.
     * Giá trị không nhận ra được giữ nguyên để kiểm tra ngày báo lỗi theo từng dòng.
     */
    private function normalizeDate(string $value): string
    {
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'Y/m/d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }

    private function parseExcel(UploadedFile $file): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages(['file' => 'Tệp Excel không hợp lệ.']);
        }
        try {
            $size = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $size += $zip->statIndex($index)['size'];
                if ($size > 20 * 1024 * 1024 || $zip->numFiles > 1000) {
                    throw ValidationException::withMessages(['file' => 'Tệp Excel giải nén quá lớn. Hãy dùng mẫu đơn giản tối đa 31 ngày.']);
                }
            }
        } finally {
            $zip->close();
        }
        $reader = new Reader;
        try {
            $reader->open($file->getRealPath());
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    if (count($rows) >= 32) {
                        throw ValidationException::withMessages(['file' => 'Tối đa 31 ngày trong một tệp.']);
                    }
                    $values = $row->toArray();
                    foreach ($values as &$value) {
                        if ($value instanceof \DateTimeInterface) {
                            $value = $value->format('Y-m-d');
                        }
                        if (! is_scalar($value) && $value !== null) {
                            throw ValidationException::withMessages(['file' => 'Tệp có kiểu dữ liệu không được hỗ trợ.']);
                        }
                    }
                    unset($value);
                    $rows[] = $values;
                }
                break;
            }
            $temporary = tmpfile();
            if ($temporary === false) {
                throw ValidationException::withMessages(['file' => 'Không tạo được bộ nhớ tạm để đọc tệp.']);
            }
            try {
                $width = count($rows[0] ?? []);
                foreach ($rows as $row) {
                    fputcsv($temporary, array_pad($row, $width, ''), ',', '"', '');
                }
                $path = stream_get_meta_data($temporary)['uri'];

                return $this->parse(new UploadedFile($path, 'converted.csv', 'text/csv', null, true));
            } finally {
                fclose($temporary);
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['file' => 'Không đọc được Excel. Hãy dùng mẫu XLSX, một sheet, không đặt mật khẩu.']);
        } finally {
            $reader->close();
        }
    }
}
