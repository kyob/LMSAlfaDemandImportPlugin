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
/**
 * Finds LMS customers matching a demand and repeated addresses.
 */
class DemandMatcher
{
    /** @return array row index => list(candidates, building, street) */
    public static function match(array $rows)
    {
        $phones = array();
        $emails = array();
        foreach ($rows as $row) {
            if ($phone = self::phone($row['phone'])) {
                $phones[$phone] = $phone;
            }
            if ($row['email'] !== '') {
                $emails[] = mb_strtolower($row['email']);
            }
        }

        $db = LMSDB::getInstance();
        $contacts = array();
        $where = array();
        $args = array();
        if ($phones) {
            $where[] = "RIGHT(regexp_replace(cc.contact, '[^0-9]', '', 'g'), 9) IN ("
                . implode(',', array_fill(0, count($phones), '?')) . ')';
            $args = array_values($phones);
        }
        if ($emails) {
            $where[] = 'LOWER(cc.contact) IN (' . implode(',', array_fill(0, count($emails), '?')) . ')';
            $args = array_merge($args, $emails);
        }
        if ($where) {
            // customerview applies the division restrictions of the logged in user
            $contacts = $db->GetAll(
                'SELECT cc.customerid, cc.contact, c.lastname, c.name, c.status
                FROM customercontacts cc
                JOIN customerview c ON c.id = cc.customerid
                WHERE c.deleted = 0 AND (' . implode(' OR ', $where) . ')',
                $args
            ) ?: array();
        }

        $cities = array();
        $result = array();
        foreach ($rows as $i => $row) {
            $key = $row['simc'] . '|' . mb_strtolower($row['city']);
            if (!isset($cities[$key])) {
                $cities[$key] = $db->GetAll(
                    'SELECT ca.customer_id AS customerid, ca.address_id, a.street, a.house, a.flat, ls.ident AS ulic,
                        c.lastname, c.name, c.status
                    FROM customer_addresses ca
                    JOIN customerview c ON c.id = ca.customer_id
                    JOIN addresses a ON a.id = ca.address_id
                    LEFT JOIN location_cities lc ON lc.id = a.city_id
                    LEFT JOIN location_streets ls ON ls.id = a.street_id
                    WHERE c.deleted = 0 AND (lc.ident = ? OR LOWER(a.city) = ?)',
                    array($row['simc'], mb_strtolower($row['city']))
                ) ?: array();
            }

            $candidates = array();
            foreach ($contacts as $contact) {
                $phone = self::phone($row['phone']);
                if ($phone && strpos($contact['contact'], '@') === false && self::phone($contact['contact']) === $phone) {
                    self::add($candidates, $contact, 'phone');
                }
                if ($row['email'] !== '' && mb_strtolower($contact['contact']) === mb_strtolower($row['email'])) {
                    self::add($candidates, $contact, 'e-mail');
                }
            }

            $building = array();
            $street = array();
            foreach ($cities[$key] as $address) {
                if (!self::sameStreet($row, $address)) {
                    continue;
                }
                $street[$address['customerid']] = true;
                if (self::number($address['house']) !== self::number($row['building'])) {
                    continue;
                }
                $building[$address['customerid']] = true;
                // a different flat in the same building is not the same address
                if ($row['flat'] === '' || (string) $address['flat'] === ''
                    || self::number($address['flat']) === self::number($row['flat'])) {
                    self::add($candidates, $address, 'address');
                    $candidates[$address['customerid']]['address_id'] = (int) $address['address_id'];
                }
            }

            // preselect only an unambiguous phone or e-mail match
            $strong = array_filter($candidates, function ($candidate) {
                return isset($candidate['reasons']['phone']) || isset($candidate['reasons']['e-mail']);
            });

            $result[$i] = array(
                'candidates' => $candidates,
                'preselected' => count($strong) == 1 ? key($strong) : 0,
                'building' => count($building),
                'street' => count($street),
            );
        }

        return $result;
    }

    /** @return array row index => list of other row numbers with the same address */
    public static function repeatedInFile(array $rows)
    {
        $groups = array();
        foreach ($rows as $i => $row) {
            $groups[mb_strtolower($row['simc'] . '|' . $row['city'] . '|' . DemandImport::address($row))][] = $i;
        }
        $result = array();
        foreach ($groups as $group) {
            foreach ($group as $i) {
                $result[$i] = array_map(function ($j) {
                    return $j + 1;
                }, array_values(array_diff($group, array($i))));
            }
        }

        return $result;
    }

    /** @return array ids of events imported earlier for the same address, but another demand */
    public static function importedForAddress(array $row)
    {
        $line = 'Adres: ' . DemandImport::address($row);
        $events = LMSDB::getInstance()->GetAll(
            'SELECT id, note, description FROM events WHERE note LIKE ? AND description LIKE ? ORDER BY id',
            array('%' . DemandImport::MARKER . '%', '%' . addcslashes($line, '%_\\') . '%')
        ) ?: array();

        $ids = array();
        foreach ($events as $event) {
            // whole line only: "30" must not match "300"
            if (strpos($event['note'], DemandImport::MARKER . $row['hash']) === false
                && preg_match('/^' . preg_quote($line, '/') . '\s*$/mu', $event['description'])) {
                $ids[] = (int) $event['id'];
            }
        }

        return $ids;
    }

    private static function add(array &$candidates, array $data, $reason)
    {
        $id = (int) $data['customerid'];
        if (!isset($candidates[$id])) {
            $candidates[$id] = array(
                'id' => $id,
                'name' => trim($data['lastname'] . ' ' . $data['name']),
                'status' => (int) $data['status'],
                'address_id' => null,
                'reasons' => array(),
            );
        }
        $candidates[$id]['reasons'][$reason] = trans('matched by ' . $reason);
        $candidates[$id]['label'] = implode(', ', $candidates[$id]['reasons']);
    }

    private static function phone($value)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $value);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    private static function number($value)
    {
        return mb_strtolower(preg_replace('/\s+/', '', (string) $value));
    }

    private static function words($street)
    {
        $street = preg_replace('/^\s*(ul|al|pl|os|rondo|skwer)(\.|\s)\s*/iu', '', (string) $street);

        return preg_split('/[\s.\-]+/u', mb_strtolower($street), -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function sameStreet(array $row, array $address)
    {
        if ($row['ulic'] !== '' && (string) $address['ulic'] !== '') {
            return (int) $row['ulic'] === (int) $address['ulic'];
        }
        $a = self::words($row['street']);
        $b = self::words($address['street']);
        if (!$a || !$b) {
            return !$a && !$b;
        }

        // "Jarosława Dąbrowskiego" matches "Dąbrowskiego"
        return end($a) === end($b) && (!array_diff($a, $b) || !array_diff($b, $a));
    }
}
