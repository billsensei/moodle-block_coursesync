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
use core\http_client;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;

/**
 * Talks to the remote source site.
 *
 * Every failure is turned into one of this plugin's own error identifiers so the
 * user is shown a sentence they can act on, rather than a transport error or a
 * Moodle exception code. The underlying detail is kept for the debug log only.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remote_client {
    /** @var int How long to wait for the remote site, in seconds. */
    public const TIMEOUT = 20;

    /**
     * Most assignment-and-student pairs one submissions or marks call asks
     * for. On the source each pair costs a handful of queries and its text
     * and file list go into one response, all within TIMEOUT.
     */
    public const PAIRS_PER_CALL = 400;

    /**
     * @var int The same budget when every attempt is asked for: a student-assignment
     * pair may now bring several attempts back, each with its text and file list.
     * An estimate, a quarter of the above, not a measurement.
     */
    public const ATTEMPT_PAIRS_PER_CALL = 100;

    /**
     * Call block_coursesync_ping on the remote site.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param \core\http_client|null $client injected only by tests
     * @return ping_result
     */
    public static function ping(string $baseurl, string $token, ?http_client $client = null): ping_result {
        $outcome = self::call($baseurl, $token, 'block_coursesync_ping', [], $client);

        if ($outcome['errorkey'] !== null) {
            return ping_result::failure($outcome['errorkey']);
        }

        $data = $outcome['data'];

        if (!is_array($data) || empty($data['status'])) {
            return ping_result::failure('errorbadresponse');
        }

        // Everything here is displayed to a user on this site, so it is cleaned
        // where it arrives rather than at each of the places it is shown.
        return ping_result::success(
            clean_param((string) ($data['sitename'] ?? ''), PARAM_TEXT),
            clean_param((string) ($data['release'] ?? ''), PARAM_TEXT),
            clean_param($data['pluginversion'] ?? 0, PARAM_INT),
            self::clean_features($data['features'] ?? [])
        );
    }

    /**
     * The feature names a ping reported, kept to plain words.
     *
     * @param mixed $features what the remote site sent
     * @return string[]
     */
    protected static function clean_features($features): array {
        if (!is_array($features)) {
            return [];
        }

        $clean = [];

        foreach ($features as $feature) {
            if (is_string($feature) && $feature === clean_param($feature, PARAM_ALPHANUMEXT) && $feature !== '') {
                $clean[] = $feature;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * Resolve a course id or shortname on the remote site.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param string $courseref a course id or shortname as typed by the administrator
     * @param \core\http_client|null $client injected only by tests
     * @return course_result
     */
    public static function resolve_course(
        string $baseurl,
        string $token,
        string $courseref,
        ?http_client $client = null
    ): course_result {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_course', [
            'courseref' => $courseref,
        ], $client);

        if ($outcome['errorkey'] !== null) {
            return course_result::failure($outcome['errorkey']);
        }

        $data = $outcome['data'];

        if (!is_array($data) || !isset($data['id'], $data['shortname'], $data['fullname'])) {
            return course_result::failure('errorbadresponse');
        }

        return course_result::success(
            clean_param($data['id'], PARAM_INT),
            clean_param((string) $data['shortname'], PARAM_TEXT),
            clean_param((string) $data['fullname'], PARAM_TEXT),
            (bool) ($data['visible'] ?? true),
            clean_param($data['activitycount'] ?? 0, PARAM_INT)
        );
    }

    /**
     * List activities in the mapped remote course modified since a given time.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param int $since unix time; 0 asks for everything
     * @param \core\http_client|null $client injected only by tests
     * @return activities_result
     */
    public static function get_modified_activities(
        string $baseurl,
        string $token,
        int $courseid,
        int $since,
        ?http_client $client = null
    ): activities_result {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_modified_activities', [
            'courseid' => $courseid,
            'since' => $since,
        ], $client);

        if ($outcome['errorkey'] !== null) {
            return activities_result::failure($outcome['errorkey']);
        }

        $data = $outcome['data'];

        if (!is_array($data)) {
            return activities_result::failure('errorbadresponse');
        }

        $activities = [];

        foreach ($data as $row) {
            if (!is_array($row) || !isset($row['cmid'], $row['modname'], $row['name'])) {
                return activities_result::failure('errorbadresponse');
            }

            $activities[] = new activity(
                clean_param($row['cmid'], PARAM_INT),
                clean_param((string) $row['modname'], PARAM_PLUGIN),
                clean_param((string) $row['name'], PARAM_TEXT),
                clean_param((string) ($row['idnumber'] ?? ''), PARAM_TEXT),
                clean_param($row['timemodified'] ?? 0, PARAM_INT),
                clean_param((string) ($row['fingerprint'] ?? ''), PARAM_ALPHANUM)
            );
        }

        return activities_result::success($activities);
    }

    /**
     * The ordinary sections of the mapped remote course.
     *
     * Null means the sections are not available, and never means the run
     * should fail: a source running an older version has no such function, and
     * a source whose administrator built their own web service may not have
     * added it. Either way the activities are still placed as they always were.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param \core\http_client|null $client injected only by tests
     * @return array[]|null each ['id' => int, 'section' => int, 'name' => string, 'visible' => bool],
     *                      in source order; null when they could not be had
     */
    public static function get_sections(
        string $baseurl,
        string $token,
        int $courseid,
        ?http_client $client = null
    ): ?array {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_sections', [
            'courseid' => $courseid,
        ], $client);

        if ($outcome['errorkey'] !== null || !is_array($outcome['data'])) {
            return null;
        }

        $sections = [];

        foreach ($outcome['data'] as $row) {
            if (!is_array($row) || !isset($row['id'], $row['section'])) {
                return null;
            }

            $sections[] = [
                'id' => clean_param($row['id'], PARAM_INT),
                'section' => clean_param($row['section'], PARAM_INT),
                'name' => clean_param((string) ($row['name'] ?? ''), PARAM_TEXT),
                'visible' => (bool) ($row['visible'] ?? true),
                // What a source from before step 2 does not send. Null says
                // "cannot tell", which is not the same as "empty".
                'summary' => isset($row['summary']) ? (string) $row['summary'] : null,
                'summaryformat' => clean_param($row['summaryformat'] ?? FORMAT_HTML, PARAM_INT),
                'cmids' => isset($row['cmids']) && is_array($row['cmids'])
                    ? array_values(array_map('intval', $row['cmids']))
                    : null,
                'files' => self::section_files($row['files'] ?? null),
            ];
        }

        return $sections;
    }

    /**
     * The files a section's description uses, as the source listed them.
     *
     * @param mixed $files
     * @return array[] each with filepath, filename, filesize and contenthash
     */
    protected static function section_files($files): array {
        $out = [];

        foreach (is_array($files) ? $files : [] as $file) {
            if (!is_array($file) || !isset($file['filename'], $file['filepath'], $file['contenthash'])) {
                continue;
            }

            $out[] = [
                'filepath' => clean_param((string) $file['filepath'], PARAM_PATH),
                'filename' => clean_param((string) $file['filename'], PARAM_FILE),
                'filesize' => clean_param($file['filesize'] ?? 0, PARAM_INT),
                'contenthash' => clean_param((string) $file['contenthash'], PARAM_ALPHANUM),
                'timemodified' => clean_param($file['timemodified'] ?? 0, PARAM_INT),
            ];
        }

        return $out;
    }

    /**
     * Fetch one chunk of a file a section's description uses.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the remote course id
     * @param int $sectionid the section id on the source site
     * @param string $filepath
     * @param string $filename
     * @param int $offset
     * @param int $length
     * @param \core\http_client|null $client injected only by tests
     * @return file_chunk
     */
    public static function get_section_file(
        string $baseurl,
        string $token,
        int $courseid,
        int $sectionid,
        string $filepath,
        string $filename,
        int $offset,
        int $length,
        ?http_client $client = null
    ): file_chunk {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_section_file', [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ], $client);

        if ($outcome['errorkey'] !== null) {
            return file_chunk::failure($outcome['errorkey']);
        }

        return self::chunk_from($outcome['data']);
    }

    /**
     * The settings of the remote course, for copying the whole of it.
     *
     * Everything is cleaned here except the description and the format's option values, which the caller cleans
     * against what they are to become.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param \core\http_client|null $client injected only by tests
     * @return array ['errorkey' => string|null, 'data' => array|null]
     */
    public static function get_course_settings(
        string $baseurl,
        string $token,
        int $courseid,
        ?http_client $client = null
    ): array {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_course_settings', ['courseid' => $courseid], $client);

        if ($outcome['errorkey'] !== null) {
            return $outcome;
        }

        $data = $outcome['data'];

        if (!is_array($data) || !isset($data['summary'], $data['format'])) {
            return ['errorkey' => 'errorbadresponse', 'data' => null];
        }

        $settings = [
            'summary' => (string) $data['summary'],
            'summaryformat' => clean_param($data['summaryformat'] ?? FORMAT_HTML, PARAM_INT),
            'format' => clean_param((string) $data['format'], PARAM_PLUGIN),
            'lang' => clean_param((string) ($data['lang'] ?? ''), PARAM_LANG),
            'formatoptions' => [],
            'files' => [],
        ];

        foreach (course_settings::NUMBERS as $name) {
            if (isset($data[$name])) {
                $settings[$name] = clean_param($data[$name], PARAM_INT);
            }
        }

        foreach ((array) ($data['formatoptions'] ?? []) as $option) {
            if (is_array($option) && isset($option['name'], $option['value']) && is_scalar($option['value'])) {
                $settings['formatoptions'][clean_param((string) $option['name'], PARAM_ALPHANUMEXT)] = (string) $option['value'];
            }
        }

        foreach ((array) ($data['files'] ?? []) as $file) {
            if (is_array($file) && in_array($file['area'] ?? '', course_settings::AREAS, true)) {
                $settings['files'][] = [
                    'area' => $file['area'],
                    'filepath' => clean_param((string) ($file['filepath'] ?? '/'), PARAM_PATH),
                    'filename' => clean_param((string) ($file['filename'] ?? ''), PARAM_FILE),
                    'filesize' => clean_param($file['filesize'] ?? 0, PARAM_INT),
                    'contenthash' => clean_param((string) ($file['contenthash'] ?? ''), PARAM_ALPHANUM),
                ];
            }
        }

        return ['errorkey' => null, 'data' => $settings];
    }

    /**
     * Part of one of the remote course's own files.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param string $area summary or overviewfiles
     * @param string $filepath
     * @param string $filename
     * @param int $offset
     * @param int $length
     * @param \core\http_client|null $client injected only by tests
     * @return file_chunk
     */
    public static function get_course_file(
        string $baseurl,
        string $token,
        int $courseid,
        string $area,
        string $filepath,
        string $filename,
        int $offset,
        int $length,
        ?http_client $client = null
    ): file_chunk {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_course_file', [
            'courseid' => $courseid,
            'area' => $area,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ], $client);

        if ($outcome['errorkey'] !== null) {
            return file_chunk::failure($outcome['errorkey']);
        }

        return self::chunk_from($outcome['data']);
    }

    /**
     * Fetch everything needed to rebuild one activity.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $cmid the course module id on the source site
     * @param \core\http_client|null $client injected only by tests
     * @return activity_result
     */
    public static function get_activity(
        string $baseurl,
        string $token,
        int $cmid,
        ?http_client $client = null
    ): activity_result {
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_activity', [
            'cmid' => $cmid,
        ], $client);

        if ($outcome['errorkey'] !== null) {
            return activity_result::failure($outcome['errorkey']);
        }

        $data = $outcome['data'];

        if (!is_array($data) || !isset($data['cmid'], $data['modname'], $data['name'])) {
            return activity_result::failure('errorbadresponse');
        }

        return activity_result::success(activity_payload::from_response($data));
    }

    /**
     * Fetch students' gradebook grades for some of the mapped course's activities.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param int[] $cmids course module ids on the source site; 0 also asks for
     *      the course's manual grade items
     * @param \core\http_client|null $client injected only by tests
     * @param string[] $usernames the only students wanted (never empty: an
     *      empty list means every student to the source)
     * @return grades_result
     */
    public static function get_grades(
        string $baseurl,
        string $token,
        int $courseid,
        array $cmids,
        ?http_client $client = null,
        array $usernames = []
    ): grades_result {
        $items = [];

        // In batches the source accepts; the answers are put back together.
        // The manual grade items (external\get_grades::MANUAL among the ids)
        // are asked for once, in whichever batch has room.
        $ids = array_values(array_map('intval', $cmids));
        $wantmanual = in_array(external\get_grades::MANUAL, $ids, true);
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id !== external\get_grades::MANUAL));
        $batches = array_chunk($ids, external\get_grades::MAX_CMIDS);

        if ($wantmanual) {
            if ($batches && count($batches[0]) < external\get_grades::MAX_CMIDS) {
                $batches[0][] = external\get_grades::MANUAL;
            } else {
                array_unshift($batches, [external\get_grades::MANUAL]);
            }
        }

        foreach ($batches as $batch) {
            $outcome = self::call_for_students($baseurl, $token, 'block_coursesync_get_grades', [
                'courseid' => $courseid,
                'cmids' => $batch,
            ], $usernames, $client);

            if ($outcome['errorkey'] === 'errornopermission') {
                // The account may well hold the sync permission: what it
                // lacks here is the separate one for grades, so say that.
                return grades_result::failure('errornogradepermission');
            }

            if ($outcome['errorkey'] === 'errorpluginmissing') {
                // The source answered as Course Sync (the connection test
                // passed), so what it lacks is this one function: a version
                // from before grade sync.
                return grades_result::failure('errorgradesourceoutdated');
            }

            if ($outcome['errorkey'] !== null) {
                return grades_result::failure($outcome['errorkey']);
            }

            $answer = grades_result::from_response($outcome['data']);

            if (!$answer->success) {
                return $answer;
            }

            $items = array_merge($items, $answer->items);
        }

        return grades_result::success($items);
    }

    /**
     * Fetch students' finished quiz attempts, as marks, for some of the
     * mapped course's quizzes.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param int[] $cmids course module ids of quizzes on the source site
     * @param \core\http_client|null $client injected only by tests
     * @param string[] $usernames the only students wanted (never empty: an
     *      empty list means every student to the source)
     * @return quiz_attempts_result
     */
    public static function get_quiz_attempts(
        string $baseurl,
        string $token,
        int $courseid,
        array $cmids,
        ?http_client $client = null,
        array $usernames = []
    ): quiz_attempts_result {
        // Refused for the same permission as grades; and a source that
        // answers as Course Sync but lacks this function is from before it.
        $translate = [
            'errornopermission' => 'errornogradepermission',
            'errorpluginmissing' => 'errorattemptsourceoutdated',
        ];
        $answers = [];

        // In batches the source accepts; the answers are put back together.
        foreach (array_chunk(array_values(array_map('intval', $cmids)), external\get_quiz_attempts::MAX_CMIDS) as $batch) {
            $outcome = self::call_for_students($baseurl, $token, 'block_coursesync_get_quiz_attempts', [
                'courseid' => $courseid,
                'cmids' => $batch,
            ], $usernames, $client);

            if ($outcome['errorkey'] !== null) {
                return quiz_attempts_result::failure($translate[$outcome['errorkey']] ?? $outcome['errorkey']);
            }

            $answer = quiz_attempts_result::from_response($outcome['data']);

            if (!$answer->success) {
                return $answer;
            }

            $answers[] = $answer;
        }

        return quiz_attempts_result::merge($answers);
    }

    /**
     * Fetch what students have handed in to some of the mapped course's
     * assignments.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param int[] $cmids course module ids of assignments on the source site
     * @param \core\http_client|null $client injected only by tests
     * @param string[] $usernames the only students wanted (never empty: an
     *      empty list means every student to the source)
     * @param bool $allattempts ask for every attempt each student handed in, not only the latest; only for a
     *      source whose ping offers it
     * @return submissions_result
     */
    public static function get_submissions(
        string $baseurl,
        string $token,
        int $courseid,
        array $cmids,
        ?http_client $client = null,
        array $usernames = [],
        bool $allattempts = false
    ): submissions_result {
        // Refused for its own permission, not the grades one; and a source
        // that answers as Course Sync but lacks the function is from before it.
        $translate = [
            'errornopermission' => 'errornosubmissionpermission',
            'errorpluginmissing' => 'errorsubmissionsourceoutdated',
        ];
        $answers = [];

        // In batches the source accepts; the answers are put back together.
        $batches = self::student_batches(
            $cmids,
            $usernames,
            external\get_submissions::MAX_CMIDS,
            $allattempts ? self::ATTEMPT_PAIRS_PER_CALL : self::PAIRS_PER_CALL
        );

        foreach ($batches as [$batch, $names]) {
            // The allattempts parameter goes only when it is wanted: a source
            // from before it existed refuses a parameter it does not know.
            $outcome = self::call_for_students($baseurl, $token, 'block_coursesync_get_submissions', [
                'courseid' => $courseid,
                'cmids' => $batch,
            ] + ($allattempts ? ['allattempts' => 1] : []), $names, $client);

            if ($outcome['errorkey'] !== null) {
                return submissions_result::failure($translate[$outcome['errorkey']] ?? $outcome['errorkey']);
            }

            $answer = submissions_result::from_response($outcome['data'], $allattempts);

            if (!$answer->success) {
                return $answer;
            }

            $answers[] = $answer;
        }

        return submissions_result::merge($answers);
    }

    /**
     * Fetch one chunk of one file from a student's submitted work.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $cmid course module id of the assignment on the source site
     * @param string $username the student
     * @param string $area submission_files or submissions_onlinetext
     * @param string $filepath
     * @param string $filename
     * @param int $offset byte to start at
     * @param int $length how many bytes to ask for
     * @param \core\http_client|null $client injected only by tests
     * @param int|null $attemptnumber the attempt the file is in; null for the latest, and then nothing is sent
     * @return file_chunk
     */
    public static function get_submission_file(
        string $baseurl,
        string $token,
        int $cmid,
        string $username,
        string $area,
        string $filepath,
        string $filename,
        int $offset,
        int $length,
        ?http_client $client = null,
        ?int $attemptnumber = null
    ): file_chunk {
        // The attempt goes only when one is named, for the same reason.
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_submission_file', [
            'cmid' => $cmid,
            'username' => $username,
            'area' => $area,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ] + ($attemptnumber === null ? [] : ['attemptnumber' => $attemptnumber]), $client);

        if ($outcome['errorkey'] !== null) {
            return file_chunk::failure($outcome['errorkey']);
        }

        return self::chunk_from($outcome['data']);
    }

    /**
     * Fetch the marks and written feedback teachers gave on some of the
     * mapped course's assignments.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $courseid the resolved remote course id
     * @param int[] $cmids course module ids of assignments on the source site
     * @param \core\http_client|null $client injected only by tests
     * @param string[] $usernames the only students wanted (never empty: an
     *      empty list means every student to the source)
     * @param bool $allattempts ask for every attempt's mark, not only the latest; only of a source whose
     *      ping offers it
     * @return marks_result
     */
    public static function get_marks(
        string $baseurl,
        string $token,
        int $courseid,
        array $cmids,
        ?http_client $client = null,
        array $usernames = [],
        bool $allattempts = false
    ): marks_result {
        // Refused for its own permission, not the grades one; and a source
        // that answers as Course Sync but lacks the function is from before it.
        $translate = [
            'errornopermission' => 'errornomarkspermission',
            'errorpluginmissing' => 'errormarkssourceoutdated',
        ];
        $answers = [];

        $batches = self::student_batches(
            $cmids,
            $usernames,
            external\get_marks::MAX_CMIDS,
            $allattempts ? self::ATTEMPT_PAIRS_PER_CALL : self::PAIRS_PER_CALL
        );

        foreach ($batches as [$batch, $names]) {
            // The allattempts parameter goes only when it is wanted, as for submissions.
            $outcome = self::call_for_students($baseurl, $token, 'block_coursesync_get_marks', [
                'courseid' => $courseid,
                'cmids' => $batch,
            ] + ($allattempts ? ['allattempts' => 1] : []), $names, $client);

            if ($outcome['errorkey'] !== null) {
                return marks_result::failure($translate[$outcome['errorkey']] ?? $outcome['errorkey']);
            }

            $answer = marks_result::from_response($outcome['data'], $allattempts);

            if (!$answer->success) {
                return $answer;
            }

            $answers[] = $answer;
        }

        return marks_result::merge($answers);
    }

    /**
     * Fetch one chunk of one file embedded in a teacher's comment on a mark.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $cmid course module id of the assignment on the source site
     * @param string $username the student
     * @param string $filepath
     * @param string $filename
     * @param int $offset byte to start at
     * @param int $length how many bytes to ask for
     * @param \core\http_client|null $client injected only by tests
     * @param int|null $attemptnumber the attempt whose comment holds the file; null for the latest, and then
     *      nothing is sent
     * @return file_chunk
     */
    public static function get_mark_file(
        string $baseurl,
        string $token,
        int $cmid,
        string $username,
        string $filepath,
        string $filename,
        int $offset,
        int $length,
        ?http_client $client = null,
        ?int $attemptnumber = null
    ): file_chunk {
        // The attempt goes only when one is named, so an older source is never refused.
        $outcome = self::call($baseurl, $token, 'block_coursesync_get_mark_file', [
            'cmid' => $cmid,
            'username' => $username,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ] + ($attemptnumber === null ? [] : ['attemptnumber' => $attemptnumber]), $client);

        if ($outcome['errorkey'] !== null) {
            return file_chunk::failure($outcome['errorkey']);
        }

        return self::chunk_from($outcome['data']);
    }

    /**
     * Fetch one chunk of one of an activity's files.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param int $cmid course module id on the source site
     * @param string $filearea
     * @param int $itemid
     * @param string $filepath
     * @param string $filename
     * @param int $offset byte to start at
     * @param int $length how many bytes to ask for
     * @param \core\http_client|null $client injected only by tests
     * @param string $component the file area's component, when it is not the activity's own
     * @return file_chunk
     */
    public static function get_activity_file(
        string $baseurl,
        string $token,
        int $cmid,
        string $filearea,
        int $itemid,
        string $filepath,
        string $filename,
        int $offset,
        int $length,
        ?http_client $client = null,
        string $component = ''
    ): file_chunk {
        $params = [
            'cmid' => $cmid,
            'filearea' => $filearea,
            'itemid' => $itemid,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ];

        if ($component !== '') {
            $params['component'] = $component;
        }

        $outcome = self::call($baseurl, $token, 'block_coursesync_get_activity_file', $params, $client);

        if ($outcome['errorkey'] !== null) {
            return file_chunk::failure($outcome['errorkey']);
        }

        return self::chunk_from($outcome['data']);
    }

    /**
     * Turn a file function's decoded response into a chunk, checking it
     * survived the trip.
     *
     * @param mixed $data
     * @return file_chunk
     */
    protected static function chunk_from($data): file_chunk {
        if (!is_array($data) || !isset($data['content'], $data['returned'], $data['eof'])) {
            return file_chunk::failure('errorbadresponse');
        }

        $content = base64_decode((string) $data['content'], true);

        if ($content === false || strlen($content) !== (int) $data['returned']) {
            // The chunk did not survive the trip intact.
            return file_chunk::failure('errorfiletransfer');
        }

        return file_chunk::success(
            $content,
            (int) $data['returned'],
            (bool) $data['eof'],
            (int) ($data['filesize'] ?? 0),
            (string) ($data['contenthash'] ?? '')
        );
    }

    /**
     * How to split a request about assignments and students into calls the
     * source can answer in good time.
     *
     * The work a source does is about one fixed cost per assignment and
     * student, and every call has the same short time to answer in, so the
     * activities are cut into batches the source accepts and each batch's
     * students into groups small enough that assignments times students stays
     * within PAIRS_PER_CALL. The same student turns up in several calls, once
     * for each batch of activities.
     *
     * @param int[] $cmids course module ids on the source
     * @param string[] $usernames the only students wanted; none means every
     *      student, which cannot be counted and goes in one call per batch
     * @param int $maxcmids most activities one call may name
     * @param int $pairs most student-assignment pairs one call may name
     * @return array[] each [int[] cmids, string[] usernames]
     */
    protected static function student_batches(
        array $cmids,
        array $usernames,
        int $maxcmids,
        int $pairs = self::PAIRS_PER_CALL
    ): array {
        $usernames = array_values(array_map('strval', $usernames));
        $batches = [];

        foreach (array_chunk(array_values(array_map('intval', $cmids)), $maxcmids) as $batch) {
            if (!$usernames) {
                $batches[] = [$batch, []];
                continue;
            }

            $size = max(1, intdiv($pairs, count($batch)));

            foreach (array_chunk($usernames, $size) as $names) {
                $batches[] = [$batch, $names];
            }
        }

        return $batches;
    }

    /**
     * Call a grade function for only some students - and, if the source is
     * from before it could be told which, again for all of them.
     *
     * The list goes as one parameter, one username per line: see
     * local\gradebook::only(). A source that does not know the parameter
     * refuses the whole call, as Moodle refuses any parameter it does not
     * expect ("Unexpected keys"), so it is asked once more without it -
     * exactly the call it answered before this parameter existed.
     *
     * @param string $baseurl
     * @param string $token
     * @param string $function
     * @param array $params
     * @param string[] $usernames the only students wanted; none sends no list
     * @param http_client|null $client
     * @return array{errorkey: string|null, data: mixed}
     */
    protected static function call_for_students(
        string $baseurl,
        string $token,
        string $function,
        array $params,
        array $usernames,
        ?http_client $client
    ): array {
        if (!$usernames) {
            return self::call($baseurl, $token, $function, $params, $client);
        }

        $outcome = self::call($baseurl, $token, $function, $params + ['usernames' => implode("\n", $usernames)], $client);

        if ($outcome['errorkey'] === 'errorbadrequest') {
            $outcome = self::call($baseurl, $token, $function, $params, $client);
        }

        return $outcome;
    }

    /**
     * Make one web service call and turn anything that went wrong into one of
     * this plugin's error identifiers.
     *
     * @param string $baseurl normalised base URL of the remote site
     * @param string $token the remote site's web service token
     * @param string $function the external function name
     * @param array $params parameters for the function
     * @param \core\http_client|null $client injected only by tests
     * @return array{errorkey: string|null, data: mixed}
     */
    protected static function call(
        string $baseurl,
        string $token,
        string $function,
        array $params,
        ?http_client $client = null
    ): array {
        $endpoint = remote_url::webservice_endpoint($baseurl);

        // Checked here, not only when the address was saved. A host name can
        // resolve to something different by the time it is used, and this is the
        // moment that matters. Moodle's own curl_security_helper runs as well,
        // inside http_client; this does not replace it.
        $checked = remote_url::check_and_pin($endpoint);
        $blocked = $checked['error'];

        if ($blocked !== null) {
            diagnostics::message(
                'block_coursesync: refused to call ' . $function . ': address not permitted'
            );

            return ['errorkey' => $blocked, 'data' => null];
        }

        try {
            $client = $client ?? new http_client();

            // These belong on the request rather than the client so that they
            // hold however the client was built - including the mock client the
            // tests inject.
            $response = $client->post($endpoint, [
                RequestOptions::TIMEOUT => self::TIMEOUT,
                RequestOptions::CONNECT_TIMEOUT => 10,
                // Read the body ourselves instead of letting Guzzle throw, so a
                // 404 can be told apart from a refused connection.
                RequestOptions::HTTP_ERRORS => false,
                // Certificates are verified normally. There is no bypass here and
                // there should never be one: a site whose certificate cannot be
                // verified is exactly the case this check exists to catch.
                RequestOptions::VERIFY => true,
                // A redirect is refused rather than followed. The endpoint is
                // a fixed path that never legitimately moves, and following
                // one would re-send the token (a 307/308 keeps the body) to
                // an address nobody checked - possibly plain http.
                RequestOptions::ALLOW_REDIRECTS => false,
                // Connect to the address that was just checked, not to
                // whatever the name resolves to a moment from now.
                'curl' => $checked['resolve'] === null ? [] : [CURLOPT_RESOLVE => [$checked['resolve']]],
                RequestOptions::FORM_PARAMS => array_merge([
                    'wstoken' => $token,
                    'wsfunction' => $function,
                    'moodlewsrestformat' => 'json',
                ], $params),
            ]);
        } catch (\Throwable $e) {
            // Guzzle wraps DNS failures, refused connections, timeouts and TLS
            // verification failures. They are all "we could not talk to it".
            diagnostics::message(
                'block_coursesync: transport failure calling ' . $function . ': '
                    . self::redact($e->getMessage())
            );

            return ['errorkey' => self::classify_transport_error($e), 'data' => null];
        }

        return self::interpret_response($response, $function);
    }

    /**
     * Turn the remote site's answer into a result: the decoded data, or one of
     * this plugin's error identifiers.
     *
     * @param ResponseInterface $response what came back
     * @param string $function the external function that was called, for the debug log
     * @return array{errorkey: string|null, data: mixed}
     */
    protected static function interpret_response(ResponseInterface $response, string $function): array {
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status >= 300 && $status < 400) {
            // Almost always an address typed slightly differently from the
            // site's own (www., a path, http for https).
            return ['errorkey' => 'errorredirected', 'data' => null];
        }

        if ($status === 404) {
            // Something answered, but the web service endpoint is not there.
            return ['errorkey' => 'errornotmoodle', 'data' => null];
        }

        if ($status !== 200) {
            diagnostics::message("block_coursesync: {$function} got HTTP {$status}");

            return ['errorkey' => 'errorunreachable', 'data' => null];
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            // An HTML login page, a holding page, a proxy notice - anything but
            // a Moodle web service. Almost always the wrong URL.
            return ['errorkey' => 'errornotmoodle', 'data' => null];
        }

        if (isset($decoded['exception']) || isset($decoded['errorcode'])) {
            return [
                'errorkey' => self::classify_moodle_error((string) ($decoded['errorcode'] ?? '')),
                'data' => null,
            ];
        }

        return ['errorkey' => null, 'data' => $decoded];
    }

    /**
     * Remove anything token-shaped from a message before it is written anywhere.
     *
     * The token travels in the request body rather than the URL, so it should
     * never appear in an exception message. This is here so that "should never"
     * does not have to be relied on: a client library that decides to quote the
     * request it was given still cannot put a working token into a log.
     *
     * @param string $message
     * @return string
     */
    protected static function redact(string $message): string {
        return preg_replace('/\b[a-f0-9]{32}\b/i', '[token removed]', $message);
    }

    /**
     * Decide which message fits a transport-level failure.
     *
     * @param \Throwable $e
     * @return string language string identifier
     */
    public static function classify_transport_error(\Throwable $e): string {
        $message = strtolower($e->getMessage());

        if (str_contains($message, 'ssl') || str_contains($message, 'certificate')) {
            return 'errorcertificate';
        }

        // Moodle blocks requests that fail this site's own outgoing request
        // rules before they are ever sent.
        if (str_contains($message, 'blocked')) {
            return 'errorblocked';
        }

        return 'errorunreachable';
    }

    /**
     * Map a Moodle web service error code to one of our messages.
     *
     * @param string $errorcode the errorcode from the remote site's JSON response
     * @return string language string identifier
     */
    public static function classify_moodle_error(string $errorcode): string {
        $map = [
            // The token itself is not usable.
            'invalidtoken' => 'errorbadtoken',
            'invalidtokensession' => 'errorbadtoken',
            'expiredtoken' => 'errorbadtoken',

            'sitemaintenance' => 'errormaintenance',

            // The token is real, but the service behind it is not available.
            'enablewsdescription' => 'errorserviceunavailable',
            'servicenotavailable' => 'errorserviceunavailable',
            'accessexception' => 'errorserviceunavailable',

            // The account behind the token lacks the capability.
            'nopermissions' => 'errornopermission',
            'requirecapability' => 'errornopermission',

            // No such function over there, so the plugin is probably missing.
            'invalidrecord' => 'errorpluginmissing',
            'unknownfunction' => 'errorpluginmissing',

            // The sync account holds the sync permission but cannot see the
            // course, because it is neither enrolled nor allowed to view courses
            // without participating.
            'requireloginerror' => 'errorcoursenotvisible',

            // Raised by this plugin's own functions on the source site.
            'errorcoursenotfound' => 'errorcoursenotfound',
            'erroractivitynotfound' => 'erroractivitynotfound',
            'errorunsupportedtype' => 'errorunsupportedtype',
            'errorfilenotfound' => 'errorfilenotfound',
            'errorfilenotallowed' => 'errorfilenotallowed',
            'errorgradeexportdisabled' => 'errorgradeexportoff',
            'errorsubmissionexportdisabled' => 'errorsubmissionexportoff',
            'errormarksexportdisabled' => 'errormarksexportoff',
            'invalidparameter' => 'errorbadrequest',
            'invalidrecordunknown' => 'errorcoursenotfound',
        ];

        if (isset($map[$errorcode])) {
            return $map[$errorcode];
        }

        diagnostics::message('block_coursesync: unmapped remote errorcode ' . $errorcode);

        return 'errorremoterefused';
    }
}
