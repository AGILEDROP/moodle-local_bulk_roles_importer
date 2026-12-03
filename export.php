<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Download selected role presets as a ZIP archive.
 *
 * @package     local_bulk_roles_importer
 * @copyright   Agiledrop, 2026
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_bulk_roles_importer\form\export_form;
use local_bulk_roles_importer\roles_exporter;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/filelib.php');

require_login(null, false);
$context = context_system::instance();
require_capability('moodle/site:config', $context);
admin_externalpage_setup('local_bulk_roles_importer_export');

$title = get_string('export:pagetitle', 'local_bulk_roles_importer');
$PAGE->set_url(new moodle_url('/local/bulk_roles_importer/export.php'));
$PAGE->set_title($title);
$PAGE->set_heading($title);

$roles = role_fix_names(get_all_roles(), $context, ROLENAME_ORIGINAL);
$mform = new export_form(null, ['roles' => $roles]);
if ($mform->is_cancelled()) {
    redirect(new moodle_url('/admin/search.php', null, 'linkusers'));
}

$error = null;
if ($data = $mform->get_data()) {
    try {
        $archive = (new roles_exporter())->create_archive(array_keys(array_filter($data->roles)));
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
    if ($error === null) {
        send_temp_file($archive, 'roles-' . userdate(time(), '%Y%m%d-%H%M%S', 99, false) . '.zip');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if ($error !== null) {
    echo $OUTPUT->notification(s($error), 'error');
}
$mform->display();
echo $OUTPUT->footer();
