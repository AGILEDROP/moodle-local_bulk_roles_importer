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

use core_role_preset;
use moodle_exception;

/**
 * Builds a temporary archive without changing role definitions or import state.
 */
class roles_exporter {
    /**
     * Export selected role IDs. The returned file belongs to this request's temporary storage.
     *
     * @param int[] $roleids Selected role IDs.
     * @return string Absolute path to the completed ZIP archive.
     * @throws moodle_exception If the selection is invalid or the archive cannot be created.
     */
    public function create_archive(array $roleids): string {
        global $DB;

        if (!$roleids) {
            throw new moodle_exception('export:selectroles', 'local_bulk_roles_importer');
        }
        foreach ($roleids as $roleid) {
            if ((!is_int($roleid) && !(is_string($roleid) && ctype_digit($roleid))) || (int)$roleid <= 0) {
                throw new moodle_exception('export:invalidroles', 'local_bulk_roles_importer');
            }
        }
        $roleids = array_unique(array_map('intval', $roleids));
        $roles = $DB->get_records_list('role', 'id', $roleids, 'sortorder ASC, id ASC');
        if (count($roles) !== count($roleids)) {
            throw new moodle_exception('export:invalidroles', 'local_bulk_roles_importer');
        }

        $directory = make_request_directory();
        try {
            $files = [];
            $usednames = [];
            foreach ($roles as $role) {
                // Restrict archive entry names to a portable, flat namespace.
                $basename = clean_param($role->shortname, PARAM_ALPHANUMEXT);
                $basename = $basename !== '' ? $basename : 'role';
                $filename = $basename . '.xml';
                while (isset($usednames[strtolower($filename)])) {
                    $basename .= '-' . $role->id;
                    $filename = $basename . '.xml';
                }
                $usednames[strtolower($filename)] = true;
                $filepath = $directory . '/' . $filename;
                $xml = core_role_preset::get_export_xml($role->id);
                if (file_put_contents($filepath, $xml) !== strlen($xml)) {
                    throw new moodle_exception('export:failed', 'local_bulk_roles_importer');
                }
                $files[$filename] = $filepath;
            }
            $archive = $directory . '/roles.zip';
            if (!$this->get_packer()->archive_to_pathname($files, $archive, false)) {
                throw new moodle_exception('export:failed', 'local_bulk_roles_importer');
            }
            foreach ($files as $filepath) {
                unlink($filepath);
            }
            return $archive;
        } catch (\Throwable $e) {
            remove_dir($directory);
            throw $e;
        }
    }

    /**
     * Get Moodle's ZIP implementation.
     *
     * @return \file_packer
     */
    protected function get_packer(): \file_packer {
        return get_file_packer('application/zip');
    }
}
