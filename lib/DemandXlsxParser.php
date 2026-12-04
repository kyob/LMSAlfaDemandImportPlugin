<?php

/*
 * Copyright (C) 2026 Łukasz Kopiszka
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License Version 2
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */

/**
 * Reads the XLSX export of demands from internet.gov.pl.
 */
class DemandXlsxParser
{
    const MAX_ROWS = 200;

    // row key => beginning of the normalized column header
    const COLUMNS = array(
        'reported' => 'data zgłoszenia',
        'terc' => 'terc',
        'commune' => 'gmina',
        'simc' => 'simc',
        'city' => 'miejscowość',
        'ulic' => 'symbol ulic',
        'street' => 'ulica',
        'building' => 'nr budynku',
        'flat' => 'nr lokalu',
        'latitude' => 'szerokość geograficzna',
        'longitude' => 'długość geograficzna',
        'name' => 'zgłaszający',
        'email' => 'adres e-mail',
        'phone' => 'numer telefonu',
        'downlink' => 'oczekiwana prędkość internetu: downlink',
        'uplink' => 'oczekiwana prędkość internetu: uplink',
        'improvement' => 'czy zgłoszenie dot',
    );

    /**
     * @return array list of rows
     * @throws RuntimeException with a translated message
     */
    public static function parse($filename)
    {
        $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
        $reader->setReadDataOnly(true);

        try {
            if (!$reader->canRead($filename)) {
                throw new RuntimeException(trans('This is not a valid XLSX file!'));
            }
            $info = $reader->listWorksheetInfo($filename);
            if (empty($info) || $info[0]['totalRows'] > self::MAX_ROWS + 1) {
                throw new RuntimeException(trans('File contains more than $a rows!', self::MAX_ROWS));
            }
            $sheet = $reader->load($filename)->getSheet(0);
            // raw values: no formula calculation, no formatting
            $data = $sheet->toArray(null, false, false, false);
        } catch (\PhpOffice\PhpSpreadsheet\Exception $e) {
            error_log('LMSAlfaDemandImportPlugin: ' . $e->getMessage());
            throw new RuntimeException(trans('This is not a valid XLSX file!'));
        }

        $header = array_map(array(__CLASS__, 'normalize'), (array) array_shift($data));
        $index = array();
        $missing = array();
        foreach (self::COLUMNS as $key => $prefix) {
            foreach ($header as $i => $title) {
                if (($key === 'ulic' || $key === 'terc' || $key === 'simc' || $key === 'street')
                    ? $title === $prefix : strpos($title, $prefix) === 0) {
                    $index[$key] = $i;
                    break;
                }
            }
            if (!isset($index[$key])) {
                $missing[] = $prefix;
            }
        }
        if ($missing) {
            throw new RuntimeException(trans('Missing columns: $a', implode(', ', $missing)));
        }

        $rows = array();
        foreach ($data as $line) {
            $row = array();
            foreach ($index as $key => $i) {
                $row[$key] = self::clean($line[$i] ?? '');
            }
            if (implode('', $row) === '') {
                continue;
            }
            $row['hash'] = substr(sha1(implode('|', array(
                $row['reported'], $row['terc'], $row['simc'], $row['ulic'], $row['building'],
                $row['flat'], $row['name'], $row['phone'], $row['email'],
            ))), 0, 16);
            // Excel serial date
            if (is_numeric($row['reported'])) {
                $row['reported'] = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $row['reported'])
                    ->format('Y/m/d H:i');
            }
            $rows[] = $row;
        }
        if (empty($rows)) {
            throw new RuntimeException(trans('File does not contain any demands!'));
        }

        return $rows;
    }

    private static function normalize($value)
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value)));
    }

    private static function clean($value)
    {
        $value = strip_tags((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);

        return mb_substr(trim($value), 0, 255);
    }
}
