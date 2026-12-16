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
 * Site-wide settings for block_coursesync.
 *
 * Grade sync is the one part of Course Sync that moves people's data between
 * sites, so it is off until an administrator turns it on - separately for
 * each direction, since a site is usually only one side of the connection.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The one-page way to do the source site's web service steps. An external page, so it is also in the admin tree and
// the admin search; the heading below links to it from this page.
$ADMIN->add('blocksettings', new admin_externalpage(
    'block_coursesync_checklist',
    get_string('checklisttitle', 'block_coursesync'),
    new moodle_url('/blocks/coursesync/checklist.php'),
    'moodle/site:config'
));

$ADMIN->add('blocksettings', new admin_externalpage(
    'block_coursesync_preparesource',
    get_string('preparetitle', 'block_coursesync'),
    new moodle_url('/blocks/coursesync/preparesource.php'),
    'moodle/site:config'
));

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'block_coursesync/checklistheading',
        get_string('checklistheading', 'block_coursesync'),
        get_string('checklistheading_desc', 'block_coursesync', (new moodle_url('/blocks/coursesync/checklist.php'))->out())
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/teacherrolesheading',
        get_string('teacherrolesheading', 'block_coursesync'),
        get_string('teacherrolesheading_desc', 'block_coursesync')
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/prepareheading',
        get_string('prepareheading', 'block_coursesync'),
        get_string('prepareheading_desc', 'block_coursesync', (new moodle_url('/blocks/coursesync/preparesource.php'))->out())
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/backgroundheading',
        get_string('settingsbackground', 'block_coursesync'),
        get_string('settingsbackground_desc', 'block_coursesync')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/runinbackground',
        get_string('runinbackground', 'block_coursesync'),
        get_string('runinbackground_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowscheduledsync',
        get_string('allowscheduledsync', 'block_coursesync'),
        get_string('allowscheduledsync_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/gradesheading',
        get_string('settingsgrades', 'block_coursesync'),
        get_string('settingsgrades_desc', 'block_coursesync')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowgradeexport',
        get_string('allowgradeexport', 'block_coursesync'),
        get_string('allowgradeexport_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowgradepull',
        get_string('allowgradepull', 'block_coursesync'),
        get_string('allowgradepull_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/submissionsheading',
        get_string('settingssubmissions', 'block_coursesync'),
        get_string('settingssubmissions_desc', 'block_coursesync')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowsubmissionexport',
        get_string('allowsubmissionexport', 'block_coursesync'),
        get_string('allowsubmissionexport_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowsubmissionpull',
        get_string('allowsubmissionpull', 'block_coursesync'),
        get_string('allowsubmissionpull_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/attemptsheading',
        get_string('settingsattempts', 'block_coursesync'),
        get_string('settingsattempts_desc', 'block_coursesync')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowattemptsexport',
        get_string('allowattemptsexport', 'block_coursesync'),
        get_string('allowattemptsexport_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowattemptspull',
        get_string('allowattemptspull', 'block_coursesync'),
        get_string('allowattemptspull_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_heading(
        'block_coursesync/marksheading',
        get_string('settingsmarks', 'block_coursesync'),
        get_string('settingsmarks_desc', 'block_coursesync')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowmarksexport',
        get_string('allowmarksexport', 'block_coursesync'),
        get_string('allowmarksexport_desc', 'block_coursesync'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_coursesync/allowmarkspull',
        get_string('allowmarkspull', 'block_coursesync'),
        get_string('allowmarkspull_desc', 'block_coursesync'),
        0
    ));
}
