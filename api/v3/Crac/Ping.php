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

/**
 * Adjust Metadata for Crac.ping
 *
 * @param array<string, mixed> $params
 */
function _civicrm_api3_crac_ping_spec(&$params): void {
  $params['entity_table'] = [
    'name'         => 'entity_table',
    'api.required' => 1,
    'title'        => 'Resource type',
    'description'  => 'entity table or any other string identifying the type',
  ];
  $params['entity_id']    = [
    'name'         => 'entity_id',
    'api.required' => 1,
    'title'        => 'Resource ID',
    'description'  => 'ID of the resource being used',
  ];
  $params['ttl']          = [
    'name'        => 'ttl',
    'api.default' => 10,
    'title'       => 'TTL (in seconds)',
    'description' => 'ID of the resource being used',
  ];
  $params['contact_id']   = [
    'name'         => 'contact_id',
    'api.required' => 0,
    'title'        => 'User Contact ID',
    'description'  => 'Will default to the logged in contact_id',
  ];
  $params['access_type']  = [
    'name'         => 'access_type',
    'api.required' => 0,
    'title'        => 'Access Type',
    // phpcs:ignore Generic.Files.LineLength.TooLong
    'description'  => 'Indicates the type of access, as used for the message to the user. Should be one of "access", "edit" or "use".',
  ];
}

/**
 * Ping CRAC that you're using the given resource
 *
 * @see https://projekte.systopia.de/redmine/issues/7245
 *
 * @phpstan-param array{
 *   entity_table: string,
 *   entity_id: int,
 *   ttl: int,
 *   contact_id?: int,
 *   access_type?: string,
 * } $params
 *
 * @return array<string, mixed>
 */
function civicrm_api3_crac_ping($params): array {
  $resource = new CRM_Crac_Resource($params['entity_table'], $params['entity_id'], $params['ttl']);
  $resource->ping($params['contact_id'] ?? NULL);
  $access_type = $params['access_type'] ?? 'access';
  $exclude_contact = $params['contact_id'] ?? CRM_Core_Session::getLoggedInContactID();
  $users = $resource->getUsers((int) $exclude_contact, $access_type);
  return civicrm_api3_create_success($users);
}
