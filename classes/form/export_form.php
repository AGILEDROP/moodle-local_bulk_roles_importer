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
 * Role selection form for bulk export.
 *
 * @package     local_bulk_roles_importer
 * @copyright   Agiledrop, 2026
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_bulk_roles_importer\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Select role presets to download.
 */
class export_form extends \moodleform {
    /**
     * Define the selection controls.
     */
    public function definition(): void {
        $mform = $this->_form;
        $mform->addElement('static', 'description', '', get_string('export:description', 'local_bulk_roles_importer'));
        $mform->addElement('header', 'rolesheader', get_string('roles', 'core_role'));
        $this->add_checkbox_controller(1);
        foreach ($this->_customdata['roles'] as $role) {
            $label = get_string('export:rolelabel', 'local_bulk_roles_importer', (object)[
                'name' => $role->localname,
                'shortname' => s($role->shortname),
            ]);
            $mform->addElement('advcheckbox', 'roles[' . $role->id . ']', $label, '', ['group' => 1]);
            $mform->setType('roles[' . $role->id . ']', PARAM_BOOL);
        }
        $this->add_action_buttons(true, get_string('export:download', 'local_bulk_roles_importer'));
    }

    /**
     * Require at least one selected role.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Validation errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty(array_filter($data['roles'] ?? []))) {
            $firstrole = reset($this->_customdata['roles']);
            $errors[$firstrole ? 'roles[' . $firstrole->id . ']' : 'rolesheader'] =
                get_string('export:selectroles', 'local_bulk_roles_importer');
        }
        return $errors;
    }
}
