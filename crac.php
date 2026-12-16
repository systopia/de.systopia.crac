<?php

declare(strict_types = 1);

/*-------------------------------------------------------+
| Concurrent Resource Access Control (CRAC)              |
| Copyright (C) 2019 SYSTOPIA                            |
+--------------------------------------------------------+
| This program is released as free software under the    |
| Affero GPL license. You can redistribute it and/or     |
| modify it under the terms of this license which you    |
| can read by viewing the included agpl.txt or online    |
| at www.gnu.org/licenses/agpl.html. Removal of this     |
| copyright header is strictly prohibited without        |
| written permission from the original author(s).        |
+--------------------------------------------------------*/

// phpcs:disable PSR1.Files.SideEffects
require_once 'crac.civix.php';
// phpcs:enable PSR1.Files.SideEffects

/**
 * Don't log CRAC data
 *
 * @param array<string, array<string, string>> $logTableSpec
 */
function crac_civicrm_alterLogTables(&$logTableSpec): void {
  // disable logging for civicrm_resource_access
  if (isset($logTableSpec['civicrm_resource_access'])) {
    unset($logTableSpec['civicrm_resource_access']);
  }
}

/**
 * CRAC for everyone
 *
 * Implementation of hook_civicrm_alterAPIPermissions().
 *
 * @param string $entity
 * @param string $action
 * @param array<string, mixed> $params
 * @param array<string, array<list<string>|string>> $permissions
 */
function crac_civicrm_alterAPIPermissions($entity, $action, &$params, &$permissions): void {
  $permissions['crac']['ping'] = ['access CiviCRM'];
}

/**
 * Implements hook_civicrm_config().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_config
 *
 * @phpstan-param CRM_Core_Config $config
 */
function crac_civicrm_config(&$config): void {
  _crac_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_install
 */
function crac_civicrm_install(): void {
  _crac_civix_civicrm_install();
}

/**
 * @param CRM_Core_Page $page
 *
 * @return void
 */
function crac_civicrm_pageRun($page): void {
  if (CRM_Crac_Monitor::mosaicoMonitorNeeded($page)) {
    CRM_Crac_Monitor::injectMosaicoMailMonitor();
  }
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_enable
 */
function crac_civicrm_enable(): void {
  _crac_civix_civicrm_enable();
}
