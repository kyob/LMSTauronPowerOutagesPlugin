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
 * LMSTauronPowerOutagesPlugin
 * 
 * @author Łukasz Kopiszka <lukasz@alfa-system.pl>
 */
class LMSTauronPowerOutagesPlugin extends LMSPlugin
{
    const PLUGIN_NAME = 'LMS Tauron Power Outages plugin';
    const PLUGIN_DESCRIPTION = 'Shows power outages in areas served by Tauron.';
    const PLUGIN_AUTHOR = 'Łukasz Kopiszka &lt;lukasz@alfa-system.pl&gt;';
    const PLUGIN_SOFTWARE_VERSION = '1.1.1';
    const PLUGIN_DIRECTORY_NAME = 'LMSTauronPowerOutagesPlugin';

    public function registerHandlers()
    {
        $this->handlers = array(
            'smarty_initialized' => array(
                'class' => 'TauronPowerOutagesHandler',
                'method' => 'smartyTauronPowerOutages'
            ),
            'modules_dir_initialized' => array(
                'class' => 'TauronPowerOutagesHandler',
                'method' => 'modulesDirTauronPowerOutages'
            ),
            'welcome_before_module_display' => array(
                'class' => 'TauronPowerOutagesHandler',
                'method' => 'welcomeTauronPowerOutages'
            ),
            'access_table_initialized' => array(
                'class' => 'TauronPowerOutagesHandler',
                'method' => 'accessTableInit'
            ),
        );
    }
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'handlers' . DIRECTORY_SEPARATOR . 'TauronPowerOutagesHandler.php';
