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

class AlfaDemandImportHandler
{
    private static function dir($name)
    {
        return PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSAlfaDemandImportPlugin::PLUGIN_DIRECTORY_NAME
            . DIRECTORY_SEPARATOR . $name;
    }

    public function menuInit(array $hook_data = array())
    {
        $hook_data['timetable']['submenu'][] = array(
            'name' => trans('Demand import'),
            'link' => '?m=demandimport',
            'tip' => trans('Import demands from XLSX file into timetable'),
            'prio' => 220,
        );
        return $hook_data;
    }

    public function smartyInit(Smarty $hook_data)
    {
        $template_dirs = $hook_data->getTemplateDir();
        array_unshift($template_dirs, self::dir('templates'));
        $hook_data->setTemplateDir($template_dirs);
        return $hook_data;
    }

    public function modulesDirInit(array $hook_data = array())
    {
        array_unshift($hook_data, self::dir('modules'));
        return $hook_data;
    }

    public function accessTableInit()
    {
        $access = AccessRights::getInstance();
        $access->insertPermission(
            new Permission(
                'demandimport_full_access',
                trans('Demand import'),
                '^demandimport$'
            ),
            AccessRights::FIRST_FORBIDDEN_PERMISSION
        );
    }
}
