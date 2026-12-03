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

use advanced_testcase;
use context_system;
use core_role_preset;
use local_bulk_roles_importer\local\util\file_roles_importer_strategy;
use moodle_exception;
use ZipArchive;

#[\PHPUnit\Framework\Attributes\CoversClass(roles_exporter::class)]
/**
 * Integration tests for bulk role export.
 *
 * @covers \local_bulk_roles_importer\roles_exporter
 * @copyright Agiledrop, 2026
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roles_exporter_test extends advanced_testcase {
    /**
     * Selected roles retain all preset data, and the ZIP can update them through the importer.
     */
    public function test_export_and_reimport(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $first = create_role('Review & teach', 'reviewer', '<p>Special & multilingual: č</p>', 'teacher');
        $second = create_role('Linked role', 'linked', '', 'student');
        create_role('Excluded role', 'excluded', '');
        set_role_contextlevels($first, [CONTEXT_COURSE, CONTEXT_MODULE]);
        $context = context_system::instance();
        assign_capability('moodle/course:view', CAP_ALLOW, $first, $context);
        assign_capability('moodle/course:update', CAP_PREVENT, $first, $context);
        assign_capability('moodle/role:manage', CAP_PROHIBIT, $first, $context);
        foreach (['assign', 'override', 'switch', 'view'] as $type) {
            $DB->insert_record('role_allow_' . $type, ['roleid' => $first, 'allow' . $type => $second]);
        }
        $expected = core_role_preset::get_export_xml($first);
        $archive = (new roles_exporter())->create_archive([$first, $second, $first]);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($archive));
        $this->assertSame(2, $zip->numFiles);
        $this->assertSame($expected, $zip->getFromName('reviewer.xml'));
        $this->assertSame(core_role_preset::get_export_xml($second), $zip->getFromName('linked.xml'));
        $zip->close();
        // XML source files are removed once the ZIP is complete.
        $this->assertSame(['roles.zip'], array_values(array_diff(scandir(dirname($archive)), ['.', '..'])));
        $this->assertFalse(get_config('local_bulk_roles_importer', 'roleslastimport'));

        $DB->set_field('role', 'description', 'Changed', ['id' => $first]);
        assign_capability('moodle/course:view', CAP_PREVENT, $first, $context, true);
        $importer = new roles_importer('task');
        $importer->set_import_filepath($archive);
        ob_start();
        try {
            $importer->import_roles('file');
        } finally {
            ob_end_clean();
        }
        $this->assertSame($expected, core_role_preset::get_export_xml($first));
    }

    /**
     * A single selected role remains a ZIP and does not pull in referenced roles.
     */
    public function test_single_role_does_not_include_dependencies(): void {
        global $DB;
        $this->resetAfterTest();
        $first = create_role('Selected', 'selected', '');
        $second = create_role('Dependency', 'dependency', '');
        $DB->insert_record('role_allow_assign', ['roleid' => $first, 'allowassign' => $second]);
        $archive = (new roles_exporter())->create_archive([$first]);
        $roles = (new file_roles_importer_strategy($archive))->get_roles();
        $this->assertCount(1, $roles);
        $this->assertSame('selected', $roles[0]->shortname);
        $this->assertStringContainsString('<shortname>dependency</shortname>', $roles[0]->xml);
    }

    /**
     * Selecting every defined role exports every role exactly once.
     */
    public function test_all_roles(): void {
        $this->resetAfterTest();
        $roles = get_all_roles();
        $archive = (new roles_exporter())->create_archive(array_keys($roles));
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($archive));
        $this->assertSame(count($roles), $zip->numFiles);
        foreach ($roles as $role) {
            $this->assertSame(core_role_preset::get_export_xml($role->id), $zip->getFromName($role->shortname . '.xml'));
        }
        $zip->close();
    }

    /**
     * Invalid IDs cannot yield partial archives.
     *
     * @dataProvider invalid_selection_provider
     * @param array $selection Submitted IDs.
     * @param string $errorcode Expected error.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_selection_provider')]
    public function test_invalid_selection(array $selection, string $errorcode): void {
        $this->resetAfterTest();
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string($errorcode, 'local_bulk_roles_importer'));
        (new roles_exporter())->create_archive($selection);
    }

    /**
     * Invalid selection cases.
     *
     * @return array
     */
    public static function invalid_selection_provider(): array {
        return [
            'empty' => [[], 'export:selectroles'],
            'deleted' => [[999999999], 'export:invalidroles'],
            'zero' => [[0], 'export:invalidroles'],
            'negative' => [[-1], 'export:invalidroles'],
            'text' => [['invalid'], 'export:invalidroles'],
            'fraction' => [[1.5], 'export:invalidroles'],
        ];
    }

    /**
     * Sanitised names remain flat and unique even on case-insensitive filesystems.
     */
    public function test_safe_filenames(): void {
        global $DB;
        $this->resetAfterTest();
        $first = create_role('First', 'first', '');
        $second = create_role('Second', 'second', '');
        // Simulate legacy shortnames that normal Moodle forms would not accept.
        $DB->set_field('role', 'shortname', '../same', ['id' => $first]);
        $DB->set_field('role', 'shortname', 'same', ['id' => $second]);
        $archive = (new roles_exporter())->create_archive([$first, $second]);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($archive));
        $this->assertSame(2, $zip->numFiles);
        $this->assertNotFalse($zip->getFromName('same.xml'));
        $this->assertNotFalse($zip->getFromName('same-' . $second . '.xml'));
        $zip->close();
    }

    /**
     * Failed ZIP creation removes the whole temporary export directory.
     */
    public function test_archive_failure_cleans_temporary_files(): void {
        $this->resetAfterTest();
        $role = create_role('Export failure', 'failure', '');
        $directory = null;
        $packer = $this->createMock(\zip_packer::class);
        $packer->method('archive_to_pathname')->willReturnCallback(function ($files, $archive) use (&$directory) {
            $directory = dirname($archive);
            file_put_contents($archive, 'partial archive');
            return false;
        });
        $exporter = $this->getMockBuilder(roles_exporter::class)->onlyMethods(['get_packer'])->getMock();
        $exporter->method('get_packer')->willReturn($packer);
        try {
            $exporter->create_archive([$role]);
            $this->fail('Expected archive failure.');
        } catch (moodle_exception $e) {
            $this->assertSame('export:failed', $e->errorcode);
        }
        $this->assertNotNull($directory);
        $this->assertDirectoryDoesNotExist($directory);
    }
}
