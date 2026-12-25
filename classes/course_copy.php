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

namespace block_coursesync;

use block_coursesync\local\course_settings;
use block_coursesync\local\diagnostics;
use block_coursesync\local\file_sync;
use block_coursesync\local\section_map;
use core\http_client;

/**
 * Make a new course here to hold a copy of a whole course on the source site.
 *
 * It starts from a course that already has a connected block, because that connection's token is what reads the
 * source; choosing which course to read with it is a configuring decision. It makes the course, hidden, with the
 * source's settings, gives it a block with the same connection mapped to the source course, and leaves the copying of
 * sections and activities to an ordinary sync of that block.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_copy {
    /** @var int The most files a course's description and image may bring. */
    protected const MAX_FILES = 50;

    /** @var int The largest of them. */
    protected const MAX_FILE_BYTES = 52428800;

    /**
     * The categories a person may put a copied course in.
     *
     * @return string[] names by category id
     */
    public static function categories(): array {
        $categories = \core_course_category::make_categories_list('moodle/course:create');

        foreach (array_keys($categories) as $id) {
            if (!has_capability('block/coursesync:createcourse', \context_coursecat::instance($id))) {
                unset($categories[$id]);
            }
        }

        return $categories;
    }

    /**
     * May the signed-in person start a copy from this course's block?
     *
     * @param \context_course $context the course they start from
     * @return bool
     */
    public static function can_start(\context_course $context): bool {
        return has_capability('block/coursesync:configure', $context) && self::categories() !== [];
    }

    /**
     * Create the course, its block and the connection. Nothing is created if the source course cannot be read.
     *
     * @param int $blockinstanceid the block whose connection reads the source
     * @param int $courseid the course that block is in
     * @param string $courseref the source course's id or shortname
     * @param int $categoryid where the new course goes
     * @param string $fullname empty to use the source's
     * @param string $shortname empty to use the source's
     * @param http_client|null $client injected only by tests
     * @param callable|null $aftercreate called with the new course once it exists; injected only by tests
     * @return course_copy_result
     */
    public static function create(
        int $blockinstanceid,
        int $courseid,
        string $courseref,
        int $categoryid,
        string $fullname = '',
        string $shortname = '',
        ?http_client $client = null,
        ?callable $aftercreate = null
    ): course_copy_result {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/course/lib.php');

        // Checked here as well as on the page: this is the whole of the permission to read the source and make a course.
        require_capability('block/coursesync:configure', \context_course::instance($courseid));
        $categorycontext = \context_coursecat::instance($categoryid);
        require_capability('moodle/course:create', $categorycontext);
        require_capability('block/coursesync:createcourse', $categorycontext);

        $block = $DB->get_record('block_instances', ['id' => $blockinstanceid, 'blockname' => 'coursesync'], '*', MUST_EXIST);

        if (\context_block::instance($block->id)->get_course_context()->instanceid != $courseid) {
            throw new \moodle_exception('invalidcontext', 'error');
        }

        $record = connection::get($blockinstanceid);
        $token = connection::is_configured($record) ? connection::get_token($blockinstanceid) : null;

        if ($token === null) {
            return course_copy_result::failure('errornotmapped');
        }

        $source = remote_client::resolve_course($record->remoteurl, $token, $courseref, $client);

        if (!$source->success) {
            return course_copy_result::failure($source->errorkey);
        }

        $notes = [];
        $outcome = remote_client::get_course_settings($record->remoteurl, $token, $source->id, $client);
        $settings = $outcome['data'];

        if ($outcome['errorkey'] !== null) {
            // A source from before this version has no such function: copy what it can give, and say so. Anything
            // else is a real failure, and no course is made.
            if (!in_array($outcome['errorkey'], ['errorpluginmissing', 'errorserviceunavailable'], true)) {
                return course_copy_result::failure($outcome['errorkey']);
            }

            $settings = null;
            $notes[] = 'copycoursenosettings';
        }

        $fullname = trim($fullname) !== '' ? trim($fullname) : $source->fullname;
        $shortname = trim($shortname) !== '' ? trim($shortname) : $source->shortname;
        $fullname = \core_text::substr($fullname, 0, 1333);
        $shortname = \core_text::substr($shortname, 0, 255);

        $lock = \core\lock\lock_config::get_lock_factory('block_coursesync')->get_lock('copycourse-' . sha1($shortname), 5);

        if (!$lock) {
            return course_copy_result::failure('errorsyncinprogress');
        }

        try {
            if ($DB->record_exists('course', ['shortname' => $shortname])) {
                return course_copy_result::failure('errorshortnametaken');
            }

            $course = create_course(self::course_data($categoryid, $fullname, $shortname, $settings, $notes));
        } finally {
            $lock->release();
        }

        // From here a course exists. If anything below throws it is deleted again, so a retry is not met by
        // "short name taken" and nobody has to remove a half-made course by hand.
        try {
            self::enrol_creator($course);

            if ($aftercreate !== null) {
                $aftercreate($course);
            }

            $sections = remote_client::get_sections($record->remoteurl, $token, $source->id, $client);
            $reach = ['baseurl' => $record->remoteurl, 'token' => $token, 'courseid' => $source->id, 'client' => $client];

            if ($settings !== null) {
                self::apply_settings($course, $settings, $reach, $notes);
            }

            if ($sections !== null) {
                section_map::copy_general($course, $sections, $reach);
            } else {
                // The sync of the new block makes the sections; the person is told why the general one is not copied.
                $notes[] = 'copycoursenosections';
            }

            $newblock = self::add_block($course);

            connection::set_url($newblock, (int) $course->id, $record->remoteurl);
            connection::set_token($newblock, $token);
            connection::record_success($newblock, (string) $record->remotesitename, (string) $record->remoterelease);
            connection::set_remote_course($newblock, $courseref, $source);
        } catch (\Throwable $e) {
            diagnostics::message('Copying a course failed and the new course was removed: ' . $e->getMessage());

            try {
                delete_course($course, false);
            } catch (\Throwable $deletefailed) {
                diagnostics::message(
                    'The half-made course ' . $course->id . ' could not be removed: ' . $deletefailed->getMessage()
                );
            }

            return course_copy_result::failure('errorcopyfailed');
        }

        $newsitems = max(0, min(10, $settings['newsitems'] ?? 0));

        return course_copy_result::success((int) $course->id, $newblock, $notes, $newsitems);
    }

    /**
     * Give a copied course its number of announcements, once its activities are in.
     *
     * Not before: while it is 0 Moodle adds no announcements forum of its own, however the course is edited in the
     * meantime. Such a forum would be matched by name with the source's, which would then never be copied. No event is
     * raised, for the same reason.
     *
     * @param int $courseid the copied course
     * @param int $newsitems the source's
     * @return void
     */
    public static function finish_announcements(int $courseid, int $newsitems): void {
        global $DB;

        if ($newsitems > 0) {
            $DB->set_field('course', 'newsitems', $newsitems, ['id' => $courseid]);
            rebuild_course_cache($courseid, true);
        }
    }

    /**
     * What create_course() is given.
     *
     * @param int $categoryid
     * @param string $fullname
     * @param string $shortname
     * @param array|null $settings the source's, or null when it could not give them
     * @param string[] $notes added to
     * @return \stdClass
     */
    protected static function course_data(
        int $categoryid,
        string $fullname,
        string $shortname,
        ?array $settings,
        array &$notes
    ): \stdClass {
        global $CFG;

        $defaults = get_config('moodlecourse');
        $format = (string) ($defaults->format ?? 'topics');

        if ($settings !== null) {
            $enabled = \core_plugin_manager::instance()->get_enabled_plugins('format');

            if (isset($enabled[$settings['format']])) {
                $format = $settings['format'];
            } else {
                $notes[] = 'copycourseformat';
            }
        }

        $data = (object) [
            'category' => $categoryid,
            'fullname' => $fullname,
            'shortname' => $shortname,
            'idnumber' => '',
            // Hidden until the person who made it has looked at it.
            'visible' => 0,
            'format' => $format,
            // The sync makes the source's sections.
            'numsections' => 0,
            // Set afterwards, without an event: with it here, Moodle would add an announcements forum of its own
            // beside the one copied from the source.
            'newsitems' => 0,
            'summary' => '',
            'summaryformat' => FORMAT_HTML,
            'startdate' => $settings['startdate'] ?? usergetmidnight(time()),
            'enddate' => $settings['enddate'] ?? 0,
        ];

        if ($data->enddate && $data->enddate < $data->startdate) {
            $data->enddate = 0;
        }

        foreach (['showgrades', 'showreports', 'showactivitydates', 'showcompletionconditions'] as $name) {
            if (isset($settings[$name])) {
                $data->$name = $settings[$name] ? 1 : 0;
            }
        }

        if (isset($settings['groupmode']) && in_array($settings['groupmode'], [NOGROUPS, SEPARATEGROUPS, VISIBLEGROUPS])) {
            $data->groupmode = $settings['groupmode'];
            $data->groupmodeforce = empty($settings['groupmodeforce']) ? 0 : 1;
        }

        // Copied activities keep their completion rules only in a course that tracks completion.
        if (isset($settings['enablecompletion']) && !empty($CFG->enablecompletion)) {
            $data->enablecompletion = $settings['enablecompletion'] ? 1 : 0;
        }

        if (!empty($settings['lang']) && get_string_manager()->translation_exists($settings['lang'], false)) {
            $data->lang = $settings['lang'];
        }

        return $data;
    }

    /**
     * What has to be written after the course exists: the format's own settings, the description and its files and
     * the course image.
     *
     * @param \stdClass $course the new course
     * @param array $settings the source's
     * @param array $reach how to reach the source: baseurl, token, courseid and client
     * @param string[] $notes added to
     * @return void
     */
    protected static function apply_settings(\stdClass $course, array $settings, array $reach, array &$notes): void {
        global $DB;

        if ($course->format === $settings['format'] && $settings['formatoptions']) {
            $format = course_get_format($course);
            $known = $format->course_format_options();
            $options = [];

            foreach ($settings['formatoptions'] as $name => $value) {
                if (isset($known[$name]['type'])) {
                    $options[$name] = clean_param($value, $known[$name]['type']);
                }
            }

            if ($options) {
                $format->update_course_format_options((object) $options);
            }
        }

        [$summary, $summaryformat] = section_map::stored_summary($settings);

        $DB->update_record('course', (object) [
            'id' => $course->id,
            'summary' => $summary,
            'summaryformat' => $summaryformat,
        ]);

        if (!self::copy_files($course, self::allowed_files($course, $settings['files'], $notes), $reach)) {
            $notes[] = 'copycoursefilesfailed';
        }

        rebuild_course_cache($course->id, true);
    }

    /**
     * The listed files this site accepts: every description file, and as much of the course image as this site's own
     * rules for course images allow (whether there are any, how many, and of what type).
     *
     * @param \stdClass $course the new course
     * @param array[] $files what the source listed
     * @param string[] $notes added to when a course image is left behind
     * @return array[]
     */
    protected static function allowed_files(\stdClass $course, array $files, array &$notes): array {
        $options = course_overviewfiles_options($course);
        $types = new \core_form\filetypes_util();
        $allowed = [];
        $images = 0;

        foreach ($files as $file) {
            if ($file['area'] === 'overviewfiles') {
                if (
                    !$options
                    || $images >= $options['maxfiles']
                    || !$types->is_allowed_file_type($file['filename'], $options['accepted_types'])
                ) {
                    $notes[] = 'copycourseimage';

                    continue;
                }

                $images++;
            }

            $allowed[] = $file;
        }

        $notes = array_values(array_unique($notes));

        return $allowed;
    }

    /**
     * Fetch the description's files and the course image.
     *
     * @param \stdClass $course the new course
     * @param array[] $files what the source listed
     * @param array $reach how to reach the source
     * @return bool false when any file did not come across
     */
    protected static function copy_files(\stdClass $course, array $files, array $reach): bool {
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();
        $all = count($files) <= self::MAX_FILES;

        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            if ($file['filesize'] > self::MAX_FILE_BYTES || $file['filename'] === '' || $file['filename'] === '.') {
                $all = false;

                continue;
            }

            $path = null;

            try {
                $path = file_sync::download(
                    static fn(int $offset) => remote_client::get_course_file(
                        $reach['baseurl'],
                        $reach['token'],
                        $reach['courseid'],
                        $file['area'],
                        $file['filepath'],
                        $file['filename'],
                        $offset,
                        file_sync::CHUNK,
                        $reach['client']
                    ),
                    $file['contenthash'],
                    $file['filesize']
                );
                $fs->create_file_from_pathname((object) [
                    'contextid' => $context->id,
                    'component' => 'course',
                    'filearea' => $file['area'],
                    'itemid' => 0,
                    'filepath' => $file['filepath'],
                    'filename' => $file['filename'],
                ], $path);
            } catch (\Throwable $e) {
                $all = false;
            } finally {
                if ($path !== null) {
                    @unlink($path);
                }
            }
        }

        return $all;
    }

    /**
     * Enrol the person who made the course in it, as Moodle's own new-course page does, so they can work in it.
     *
     * @param \stdClass $course
     * @return void
     */
    protected static function enrol_creator(\stdClass $course): void {
        global $CFG, $USER;

        require_once($CFG->libdir . '/enrollib.php');

        $context = \context_course::instance($course->id);
        $enrol = is_siteadmin() ? false : !is_viewing($context, null, 'moodle/role:assign');

        if (!empty($CFG->creatornewroleid) && $enrol && !is_enrolled($context, null, 'moodle/role:assign')) {
            enrol_try_internal_enrol($course->id, $USER->id, $CFG->creatornewroleid);
        }
    }

    /**
     * Put a Course Sync block on the new course.
     *
     * @param \stdClass $course
     * @return int the block instance id
     */
    protected static function add_block(\stdClass $course): int {
        global $DB;

        $context = \context_course::instance($course->id);
        $page = new \moodle_page();
        $page->set_context($context);
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->blocks->add_region('side-pre', false);
        $page->blocks->load_blocks();

        $existing = $DB->get_field('block_instances', 'id', ['blockname' => 'coursesync', 'parentcontextid' => $context->id]);

        if (!$existing) {
            $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');
        }

        return (int) $DB->get_field('block_instances', 'id', [
            'blockname' => 'coursesync',
            'parentcontextid' => $context->id,
        ], MUST_EXIST);
    }
}
