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
 * Prepare this site as the source of a Course Sync, from the command line.
 *
 * The same thing as Site administration > Plugins > Blocks > Course Sync > Prepare this site as a source, for sites
 * that are set up by script. Run it as the web server's user, so files Moodle makes (such as the encryption key) are
 * not left owned by someone the web server cannot be.
 *
 * It prints the setup code once, on standard output.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use block_coursesync\local\source_setup;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'course' => '',
    'category' => '',
    'username' => '',
    'dry-run' => false,
    'yes' => false,
], ['h' => 'help']);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL . '  ', $unrecognised)));
}

if ($options['help'] || ($options['course'] === '' && $options['category'] === '')) {
    cli_writeln(<<<HELP
Prepare this site as the source of a Course Sync: web services, the REST protocol, the Course Sync service, two
roles, a dedicated account that can read ONE course or category, and its token. Prints a setup code to paste into the
Course Sync block on the other site. Safe to run again.

Options:
  --course=ID_OR_SHORTNAME   the one course the sync account may read (all digits means the id)
  --category=ID              or one category (every course in it)
  --username=NAME            the sync account (default: coursesyncservice; created if missing)
  --dry-run                  show what would change and change nothing
  --yes                      do not ask for confirmation
  -h, --help                 this help

Nothing here shares students' data: grades, submissions and marks are separate switches (docs/REMOTE_SETUP.md).

Example:
  sudo -u www-data php blocks/coursesync/cli/prepare_source.php --course=HIST101 --yes
HELP);
    exit(0);
}

if ($options['course'] !== '' && $options['category'] !== '') {
    cli_error('Give --course or --category, not both.');
}

$settings = ['username' => $options['username']];

if ($options['course'] !== '') {
    $ref = $options['course'];
    $courseid = ctype_digit($ref) ? (int) $ref : (int) $DB->get_field('course', 'id', ['shortname' => $ref]);
    $settings += ['scope' => 'course', 'scopeid' => $courseid];
} else {
    $settings += ['scope' => 'category', 'scopeid' => (int) $options['category']];
}

$problem = source_setup::validate($settings);

if ($problem !== null) {
    cli_error(get_string($problem, 'block_coursesync'));
}

foreach (source_setup::plan($settings) as $step) {
    $mark = ['done' => '[ok]  ', 'todo' => '[todo]', 'blocked' => '[STOP]'][$step['state']];
    $text = get_string('prepare_' . $step['key'] . '_' . $step['state'], 'block_coursesync', $step['a']);
    cli_writeln($mark . ' ' . strip_tags($text));
}

if ($options['dry-run']) {
    cli_writeln('Dry run: nothing was changed.');
    exit(0);
}

if (!$options['yes']) {
    cli_writeln('Make these changes? Type y to go on: ');

    if (strtolower(trim((string) fgets(STDIN))) !== 'y') {
        cli_error('Nothing was changed.', 1);
    }
}

try {
    $result = source_setup::apply($settings);
} catch (moodle_exception $e) {
    cli_error($e->getMessage());
}

foreach ($result->problems as $key) {
    cli_problem(get_string($key, 'block_coursesync', $result->username));
}

cli_writeln('');
cli_writeln('Setup code (treat it like a password):');
cli_writeln($result->code);
