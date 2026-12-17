<?php
// This file is part of the LiveWebinar plugin for Moodle - http://moodle.org/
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

namespace mod_livewebinar;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/livewebinar/locallib.php');

/**
 * Access checks for the event page.
 *
 * @package    mod_livewebinar
 * @category   test
 * @covers     ::livewebinar_get_panel_url
 * @covers     ::livewebinar_request_report
 * @copyright  2026 LiveWebinar by RTCLAB Sp. z o.o.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('livewebinar_get_panel_url')]
#[\PHPUnit\Framework\Attributes\CoversFunction('livewebinar_request_report')]
final class view_test extends \advanced_testcase {
    /** @var array Original form data. */
    private $post;

    /**
     * Prepare a clean request.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->post = $_POST;
        $_POST = [];
    }

    /**
     * Restore form data even after expected exceptions.
     */
    protected function tearDown(): void {
        $_POST = $this->post;
        parent::tearDown();
    }

    /**
     * The panel uses a plain event URL, with no login parameters or credentials.
     */
    public function test_panel_url(): void {
        unset_config('appdomain', 'mod_livewebinar');
        $this->assertSame('https://app.livewebinar.com/widgets/details/42', livewebinar_get_panel_url(42)->out(false));

        set_config('appdomain', 'https://events.example.org/', 'mod_livewebinar');
        $this->assertSame('https://events.example.org/widgets/details/42', livewebinar_get_panel_url(42)->out(false));
    }

    /**
     * Create an activity context without provisioning a remote webinar.
     *
     * @param string $role Course role for the current user
     * @return \context_module
     */
    private function enrol_user(string $role): \context_module {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, $role);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $this->setUser($user);
        return \context_module::instance($page->cmid);
    }

    /**
     * A valid session key does not grant students permission to request reports.
     */
    public function test_student_cannot_request_report(): void {
        $context = $this->enrol_user('student');
        $_POST = ['genreport' => '1', 'sesskey' => sesskey()];
        $service = $this->createMock(\mod_livewebinar_client::class);
        $service->expects($this->never())->method('create_report');

        $this->expectException(\required_capability_exception::class);
        livewebinar_request_report($context, (object)['id' => 1, 'widget_id' => 42], $service, new \stdClass());
    }

    /**
     * The report handler requires both the submitted action and a matching session key.
     */
    public function test_report_requires_valid_post(): void {
        $this->setAdminUser();
        $context = \context_system::instance();
        $service = $this->createMock(\mod_livewebinar_client::class);
        $service->expects($this->never())->method('create_report');
        $activity = (object)['id' => 1, 'widget_id' => 42];

        $invalidforms = [
            [],
            ['genreport' => '1'],
            ['sesskey' => sesskey()],
            ['genreport' => '1', 'sesskey' => 'wrong'],
        ];
        foreach ($invalidforms as $data) {
            $_POST = $data;
            try {
                livewebinar_request_report($context, $activity, $service, new \stdClass());
                $this->fail('Invalid form submission accepted');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidsesskey', $e->errorcode);
            }
        }
    }

    /**
     * A repeated submission by an editing teacher must not send duplicate reports.
     */
    public function test_teacher_requests_report_once(): void {
        $context = $this->enrol_user('editingteacher');
        $_POST = ['genreport' => '1', 'sesskey' => sesskey()];
        $service = $this->createMock(\mod_livewebinar_client::class);
        $auth = new \stdClass();
        $activity = (object)['id' => 1, 'widget_id' => 42];
        $service->expects($this->once())->method('create_report')->with($auth, 42);

        livewebinar_request_report($context, $activity, $service, $auth);
        livewebinar_request_report($context, $activity, $service, $auth);
    }

    /**
     * If the API fails, a new submission can still request the report.
     */
    public function test_report_can_be_retried_after_failure(): void {
        $this->setAdminUser();
        $context = \context_system::instance();
        $_POST = ['genreport' => '1', 'sesskey' => sesskey()];
        $activity = (object)['id' => 1, 'widget_id' => 42];
        $auth = new \stdClass();
        $service = $this->createMock(\mod_livewebinar_client::class);
        $service->expects($this->once())->method('create_report')->willThrowException(new \RuntimeException('Offline'));

        try {
            livewebinar_request_report($context, $activity, $service, $auth);
            $this->fail('The failed API call should raise an exception');
        } catch (\RuntimeException $e) {
            $this->assertSame('Offline', $e->getMessage());
        }

        $retry = $this->createMock(\mod_livewebinar_client::class);
        $retry->expects($this->once())->method('create_report');
        livewebinar_request_report($context, $activity, $retry, $auth);
    }
}
