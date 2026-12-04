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

require_once PLUGINS_DIR . '/LMSAlfaDemandImportPlugin/lib/DemandXlsxParser.php';
require_once PLUGINS_DIR . '/LMSAlfaDemandImportPlugin/lib/DemandImport.php';
require_once PLUGINS_DIR . '/LMSAlfaDemandImportPlugin/lib/DemandMatcher.php';

$layout['pagetitle'] = trans('Demand import');

$maxsize = 2 * 1024 * 1024;

$csrf = $SESSION->get('demandimport_csrf');
if (empty($csrf)) {
    $csrf = bin2hex(random_bytes(16));
    $SESSION->save('demandimport_csrf', $csrf);
}

$error = array();
$batch = $SESSION->get('demandimport_batch');
$input = array();

$userlist = array_filter($LMS->GetUserNames(), function ($user) {
    return !empty($user['access']);
});
$userids = array_map('intval', array_column($userlist, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $error[] = trans('Form has expired, try again!');
    } elseif ($action === 'upload') {
        $file = $_FILES['file'] ?? null;
        if (empty($file) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $error[] = trans('File upload failed!');
        } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx' || $file['size'] > $maxsize) {
            $error[] = trans('Only XLSX files up to 2 MB are allowed!');
        } else {
            try {
                $batch = array(
                    'id' => bin2hex(random_bytes(8)),
                    'filename' => basename($file['name']),
                    'rows' => DemandXlsxParser::parse($file['tmp_name']),
                );
                $SESSION->save('demandimport_batch', $batch);
            } catch (RuntimeException $e) {
                $error[] = $e->getMessage();
            }
        }
    } elseif ($action === 'save') {
        if (empty($batch) || ($_POST['batch'] ?? '') !== $batch['id']) {
            $error[] = trans('This preview is no longer valid. Upload the file again.');
        } elseif (empty($_POST['complete'])) {
            // max_input_vars truncated the request
            $error[] = trans('Form is too large for the server. Split the file.');
        } else {
            $input = isset($_POST['row']) && is_array($_POST['row']) ? $_POST['row'] : array();
            $events = array();
            $matches = DemandMatcher::match($batch['rows']);
            foreach ($batch['rows'] as $i => $row) {
                if (empty($input[$i]['import'])) {
                    continue;
                }
                list($event, $row_errors) = DemandImport::buildEvent($row, $input[$i], $EVENTTYPES, $userids, $matches[$i]['candidates']);
                foreach ($row_errors as $row_error) {
                    $error[] = trans('Row $a:', $i + 1) . ' ' . $row_error;
                }
                if ($event) {
                    $events[] = $event;
                }
            }

            if (!$error && !$events) {
                $error[] = trans('No demands selected!');
            }

            // create nothing if any selected row is invalid
            if (!$error) {
                // drop the batch first, so a repeated submit cannot create duplicates
                $SESSION->remove('demandimport_batch');

                $divisions = $LMS->GetDivisions(array('userid' => Auth::GetCurrentUser()));
                $divisionid = is_array($divisions) && count($divisions) == 1 ? key($divisions) : null;

                $created = array();
                foreach ($events as $event) {
                    $event['divisionid'] = $divisionid;
                    $created[] = array(
                        'id' => $LMS->EventAdd($event),
                        'title' => $event['title'],
                    );
                }
                $SESSION->save('demandimport_created', $created);
                $SESSION->redirect('?m=demandimport&done=1');
            }
        }
    }
} elseif (isset($_GET['cancel'])) {
    $SESSION->remove('demandimport_batch');
    $SESSION->redirect('?m=demandimport');
}

$created = null;
if (isset($_GET['done'])) {
    $created = $SESSION->get('demandimport_created');
    $SESSION->remove('demandimport_created');
    $batch = null;
} elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // plain entry shows the upload form; the preview exists only after upload
    $batch = null;
}

$rows = array();
if (!empty($batch)) {
    $now = date('Y/m/d H:i');
    $matches = DemandMatcher::match($batch['rows']);
    $repeated = DemandMatcher::repeatedInFile($batch['rows']);
    foreach ($batch['rows'] as $i => $row) {
        $existing = DemandImport::existingEventId($row);
        $values = $input[$i] ?? null;
        $rows[$i] = $row + array(
            'address' => DemandImport::address($row),
            'existing' => $existing,
            'map' => DemandImport::mapUrl($row),
            'match' => $matches[$i],
            'custid' => (int) ($values === null ? $matches[$i]['preselected'] : ($values['custid'] ?? 0)),
            'repeated' => implode(', ', $repeated[$i]),
            'earlier' => DemandMatcher::importedForAddress($row),
            'import' => $values === null ? ($input ? false : !$existing) : !empty($values['import']),
            'title' => $values['title'] ?? DemandImport::title($row),
            'begin' => $values['begin'] ?? $now,
            'type' => (int) ($values['type'] ?? EVENT_TECHNICAL_VERIFICATION),
            'users' => isset($values['users']) && is_array($values['users']) ? array_map('intval', $values['users']) : array(),
        );
    }
}

$SMARTY->assign('error', $error);
$SMARTY->assign('csrf', $csrf);
$SMARTY->assign('batch', $batch);
$SMARTY->assign('rows', $rows);
$SMARTY->assign('created', $created);
$SMARTY->assign('userlist', $userlist);
$SMARTY->assign('eventtypes', $EVENTTYPES);
$SMARTY->assign('cstatuses', $CSTATUSES ?? array());
$SMARTY->assign('now', date('Y/m/d H:i'));
$SMARTY->display('demandimport.html');
