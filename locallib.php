<?php
// This file is part of the livewebinar plugin for Moodle - http://moodle.org/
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
 * Internal library of functions for module livewebinar
 *
 * All the livewebinar specific functions, needed to implement the module
 * logic, should go here. Never include this file from your lib.php!
 *
 * @package    mod_livewebinar
 * @copyright  LiveWebinar by RTCLAB Sp. z o.o.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/livewebinar/lib.php');
require_once($CFG->dirroot . '/mod/livewebinar/classes/client.php');

// Constants.

/**
 * Get course/cm/livewebinar objects from URL parameters. The caller must enforce access checks.
 *
 * @return array Array of ($course, $cm, $livewebinar)
 */
function livewebinar_get_instance_setup() {
    global $DB;

    $id = optional_param('id', 0, PARAM_INT); // Course_module ID.
    $n = optional_param('n', 0, PARAM_INT);
    // Livewebinar instance ID - it should be named as the first character of the module.

    if ($id) {
        $cm = get_coursemodule_from_id('livewebinar', $id, 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $livewebinar = $DB->get_record('livewebinar', ['id' => $cm->instance], '*', MUST_EXIST);
    } else if ($n) {
        $livewebinar = $DB->get_record('livewebinar', ['id' => $n], '*', MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $livewebinar->course], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('livewebinar', $livewebinar->id, $course->id, false, MUST_EXIST);
    } else {
        throw new moodle_exception('invalidcoursemodule');
    }

    return [$course, $cm, $livewebinar];
}

/**
 * Link to the event using the visitor's own LiveWebinar session.
 *
 * @param int $widgetid LiveWebinar event ID
 * @return moodle_url
 */
function livewebinar_get_panel_url(int $widgetid): moodle_url {
    $domain = get_config('mod_livewebinar', 'appdomain') ?: 'https://app.livewebinar.com';
    return new moodle_url(rtrim($domain, '/') . '/widgets/details/' . $widgetid);
}

/**
 * Request a report at most once per activity in the current Moodle session.
 *
 * @param context $context Activity context
 * @param stdClass $livewebinar Activity record
 * @param mod_livewebinar_client $service LiveWebinar client
 * @param stdClass $auth Credentials for the activity
 */
function livewebinar_request_report(
    context $context,
    stdClass $livewebinar,
    mod_livewebinar_client $service,
    stdClass $auth
): void {
    global $SESSION;

    require_capability('mod/livewebinar:addinstance', $context);
    $data = data_submitted();
    if (empty($data->genreport) || empty($data->sesskey) || !confirm_sesskey($data->sesskey)) {
        throw new moodle_exception('invalidsesskey');
    }

    if (empty($SESSION->mod_livewebinar_report_requested[$livewebinar->id])) {
        $service->create_report($auth, $livewebinar->widget_id);
        $SESSION->mod_livewebinar_report_requested[$livewebinar->id] = time();
    }
}
