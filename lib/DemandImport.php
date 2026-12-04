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
 * Maps parsed demands to LMS timetable events.
 */
class DemandImport
{
    const MARKER = 'internet.gov.pl #';

    public static function address(array $row)
    {
        $street = trim($row['street'] . ' ' . $row['building'] . ($row['flat'] === '' ? '' : '/' . $row['flat']));

        return trim($row['city'] . ', ' . $street, ', ');
    }

    public static function title(array $row)
    {
        return mb_substr(trans('Demand: $a', self::address($row)), 0, 255);
    }

    public static function description(array $row)
    {
        $gps = trim($row['latitude'] . ', ' . $row['longitude'], ', ');
        $lines = array(
            'Zgłaszający' => $row['name'],
            'Telefon' => $row['phone'],
            'E-mail' => $row['email'],
            'Adres' => self::address($row),
            'Gmina' => $row['commune'],
            'Data zgłoszenia' => $row['reported'],
            'Oczekiwany downlink [Mb/s]' => $row['downlink'],
            'Oczekiwany uplink [Mb/s]' => $row['uplink'],
            'Dotyczy poprawy usług' => $row['improvement'],
            'GPS' => $gps,
            'Mapa' => (string) self::mapUrl($row),
        );
        $result = array();
        foreach ($lines as $label => $value) {
            if ($value !== '') {
                $result[] = $label . ': ' . $value;
            }
        }

        return implode("\n", $result);
    }

    /** @return string|null link to the map for valid GPS coordinates */
    public static function mapUrl(array $row)
    {
        if (!is_numeric($row['latitude']) || !is_numeric($row['longitude'])) {
            return null;
        }

        return 'https://www.google.com/maps/search/?api=1&query=' . (float) $row['latitude'] . ',' . (float) $row['longitude'];
    }

    /** @return int|null id of an event already created from this demand */
    public static function existingEventId(array $row)
    {
        $id = LMSDB::getInstance()->GetOne(
            'SELECT id FROM events WHERE note LIKE ? ORDER BY id DESC LIMIT 1',
            array('%' . self::MARKER . $row['hash'] . '%')
        );

        return $id ? (int) $id : null;
    }

    /**
     * Validates the values entered in the preview table.
     *
     * @return array list(array|null $event, array $errors)
     */
    public static function buildEvent(array $row, array $input, array $eventtypes, array $userids, array $candidates = array())
    {
        $errors = array();

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $errors[] = trans('Event title is required!');
        } elseif (mb_strlen($title) > 255) {
            $errors[] = trans('Event title is too long!');
        }

        $begin = trim((string) ($input['begin'] ?? ''));
        $timestamp = datetime_to_timestamp($begin);
        $date = datetime_to_timestamp($begin, true);
        if (empty($timestamp)) {
            $errors[] = trans('Incorrect date format! Enter date in YYYY/MM/DD HH:MM format!');
        } elseif (!ConfigHelper::checkValue(ConfigHelper::getConfig('phpui.timetable_allow_past_events', 'true'))
            && $timestamp < time() - 3600) {
            $errors[] = trans('Events which begin in the past are not allowed!');
        }

        $type = (int) ($input['type'] ?? 0);
        if (!isset($eventtypes[$type])) {
            $errors[] = trans('Incorrect event type!');
        }

        $users = isset($input['users']) && is_array($input['users']) ? array_map('intval', $input['users']) : array();
        $users = array_values(array_unique($users));
        if (array_diff($users, $userids)) {
            $errors[] = trans('Incorrect user!');
        } elseif (!$users && ConfigHelper::checkConfig('phpui.event_user_required')) {
            $errors[] = trans('You have to assign at least one user!');
        }

        // only customers proposed for this row can be linked
        $custid = (int) ($input['custid'] ?? 0);
        if ($custid && !isset($candidates[$custid])) {
            $errors[] = trans('Incorrect customer!');
        }

        if ($errors) {
            return array(null, $errors);
        }

        return array(array(
            'title' => $title,
            'description' => self::description($row),
            'date' => $date,
            'begintime' => $timestamp - $date,
            'enddate' => $date,
            'endtime' => $timestamp - $date,
            'private' => 0,
            'note' => self::MARKER . $row['hash'],
            'type' => $type,
            'custid' => $custid ?: null,
            'address_id' => $custid ? $candidates[$custid]['address_id'] : null,
            'nodeid' => null,
            'ticketid' => null,
            'divisionid' => null,
            'userlist' => $users,
        ), array());
    }
}
