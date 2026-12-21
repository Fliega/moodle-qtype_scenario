<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_scenario\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\privacy\provider
 */
final class provider_test extends provider_testcase {
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('qtype_scenario'))->get_collection();
        $this->assertCount(10, $items);
        foreach ($items as $item) {
            $this->assertStringStartsWith('qtype_scenario_', $item->get_name());
        }
    }

    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference('qtype_scenario_scenariomode', 'resource', $user);
        set_user_preference('qtype_scenario_fatalzero', '1', $user);
        set_user_preference('qtype_scenario_weightoutcome', '0.5', $user);

        provider::export_user_preferences((int)$user->id);
        $preferences = writer::with_context(\context_system::instance())->get_user_preferences('qtype_scenario');
        $this->assertSame(get_string('mode_resource', 'qtype_scenario'), $preferences->scenariomode->value);
        $this->assertSame(get_string('yes'), $preferences->fatalzero->value);
        $this->assertSame('50%', $preferences->weightoutcome->value);
        $this->assertFalse(isset($preferences->backtrackmode));
    }
}
