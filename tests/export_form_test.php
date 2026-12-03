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
 * Export standard Moodle role presets in a ZIP archive.
 *
 * @package     local_bulk_roles_importer
 * @copyright   Agiledrop, 2026
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_bulk_roles_importer;

use context_system;
use local_bulk_roles_importer\form\export_form;

#[\PHPUnit\Framework\Attributes\CoversClass(export_form::class)]
/**
 * Exercise role selection through Moodle's form processing.
 *
 * @covers \local_bulk_roles_importer\form\export_form
 * @copyright Agiledrop, 2026
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_form_test extends \advanced_testcase {
    /**
     * Selected roles survive form submission, without selecting other roles by default.
     */
    public function test_selected_roles(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/bulk_roles_importer/export.php');
        $context = context_system::instance();
        $roles = role_fix_names(get_all_roles(), $context, ROLENAME_ORIGINAL);
        $roleid = key($roles);
        export_form::mock_submit(['roles' => [$roleid => 1], 'checkbox_controller1' => 0]);
        $form = new export_form(null, ['roles' => $roles]);
        $data = $form->get_data();
        $this->assertNotNull($data);
        $this->assertSame([$roleid], array_keys(array_filter($data->roles)));
    }

    /**
     * An empty selection displays a validation error and cannot trigger a download.
     */
    public function test_empty_selection(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/bulk_roles_importer/export.php');
        $roles = role_fix_names(get_all_roles(), context_system::instance(), ROLENAME_ORIGINAL);
        export_form::mock_submit(['roles' => [], 'checkbox_controller1' => 0]);
        $form = new export_form(null, ['roles' => $roles]);
        $this->assertNull($form->get_data());
        $this->assertStringContainsString(get_string('export:selectroles', 'local_bulk_roles_importer'), $form->render());
    }

    /**
     * A forged submission without a valid sesskey cannot export roles.
     */
    public function test_invalid_sesskey(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/bulk_roles_importer/export.php');
        $roles = role_fix_names(get_all_roles(), context_system::instance(), ROLENAME_ORIGINAL);
        export_form::mock_submit(['roles' => [key($roles) => 1], 'checkbox_controller1' => 0]);
        $_POST['sesskey'] = 'invalid';
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidsesskey', 'error'));
        $form = new export_form(null, ['roles' => $roles]);
        $form->get_data();
    }
}
