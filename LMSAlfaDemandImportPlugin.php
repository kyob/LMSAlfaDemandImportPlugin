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

class LMSAlfaDemandImportPlugin extends LMSPlugin
{
    const PLUGIN_NAME = 'LMS Alfa Demand Import plugin';
    const PLUGIN_DESCRIPTION = 'Import zapotrzebowań z internet.gov.pl (XLSX) do terminarza: podgląd, przypisanie osób, tworzenie zdarzeń.';
    const PLUGIN_AUTHOR = 'Łukasz Kopiszka &lt;lukasz@alfa-system.pl&gt;';
    const PLUGIN_DIRECTORY_NAME = 'LMSAlfaDemandImportPlugin';
    const PLUGIN_SOFTWARE_VERSION = '0.2.0';
    const PLUGIN_REPO_URL = 'https://github.com/kyob/LMSAlfaDemandImportPlugin';

    public function registerHandlers()
    {
        $this->handlers = array(
            'menu_initialized' => array(
                'class' => 'AlfaDemandImportHandler',
                'method' => 'menuInit',
            ),
            'smarty_initialized' => array(
                'class' => 'AlfaDemandImportHandler',
                'method' => 'smartyInit',
            ),
            'modules_dir_initialized' => array(
                'class' => 'AlfaDemandImportHandler',
                'method' => 'modulesDirInit',
            ),
            'access_table_initialized' => array(
                'class' => 'AlfaDemandImportHandler',
                'method' => 'accessTableInit',
            ),
        );
    }
}
