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
 * Capability definitions for block_coursesync.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [

    // Who may add a Course Sync block to a course.
    'block/coursesync:addinstance' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_BLOCK,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/site:manageblocks',
    ],

    // Who may set up the connection: the other site's address, its token, and
    // which course over there this one copies from. Separate from syncing
    // because the token usually reaches every course the other site's sync
    // account can read, so choosing the course is choosing what this site may
    // read over there - an administrator's decision, not every teacher's.
    'block/coursesync:configure' => [
        'riskbitmask' => RISK_CONFIG,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Who may copy a whole course of the other site into a new course here, in a category. It is not enough alone:
    // the copy starts from a course whose block they may configure, because the stored token is what reads the source.
    'block/coursesync:createcourse' => [
        'riskbitmask' => RISK_XSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => [
            'manager' => CAP_ALLOW,
            'coursecreator' => CAP_ALLOW,
        ],
    ],

    // Who may trigger a sync of activities from the remote course.
    // It brings content from another site into this one, and replacing a
    // changed copy deletes the old one - hence the risks. What it may create
    // is still held to the syncing person's own permissions for each type
    // (activity_handler::check_permission()).
    'block/coursesync:sync' => [
        'riskbitmask' => RISK_XSS | RISK_DATALOSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Who may read students' gradebook grades through the Course Sync web
    // service, so another site can pull them. Held by the source site's sync
    // account, never by default: copying activities and handing out people's
    // grades are separate decisions, and an account set up for the first must
    // not quietly gain the second on upgrade. Read-only here - the grades are
    // written on the other site, under its own permissions. It covers grades
    // hidden from students too (they travel with their hidden flag and stay
    // hidden there), so for this account it amounts to moodle/grade:viewhidden
    // in the courses where it is given.
    'block/coursesync:exportgrades' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [],
    ],

    // Who may pull students' grades from the other site into this course.
    // The grades are written as gradebook overrides, so holding this is not
    // enough on its own: grade_pull also requires moodle/grade:edit here.
    // Nothing happens either way until an administrator turns grade pulling
    // on for the site (block_coursesync | allowgradepull).
    'block/coursesync:pullgrades' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Who may read students' assignment submissions - their text and the files
    // they handed in - through the Course Sync web service. Held by the source
    // site's sync account, never by default, and separate from exportgrades:
    // sharing a mark and sharing the work it was given for are separate
    // decisions. Read-only here.
    'block/coursesync:exportsubmissions' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [],
    ],

    // Who may pull students' assignment submissions from the other site into
    // this course. The submissions are written as if the students had handed
    // them in, so submission_pull also requires mod/assign:grade here. Nothing
    // happens either way until an administrator turns submission pulling on
    // for the site (block_coursesync | allowsubmissionpull).
    'block/coursesync:pullsubmissions' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Who may read teachers' marks and written feedback on assignments through
    // the Course Sync web service. Held by the source site's sync account,
    // never by default, and separate from exportgrades and exportsubmissions:
    // sharing a gradebook grade, the work it was given for, and what the
    // teacher wrote about it are separate decisions. Read-only here.
    'block/coursesync:exportmarks' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [],
    ],

    // Who may pull teachers' marks and written feedback from the other site
    // into this course. They are written as if the person pulling had given
    // them, so marks_pull also requires mod/assign:grade here. Nothing happens
    // either way until an administrator turns marks pulling on for the site
    // (block_coursesync | allowmarkspull).
    'block/coursesync:pullmarks' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],
];
