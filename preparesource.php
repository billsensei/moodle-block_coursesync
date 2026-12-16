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
 * Prepare this site as the source of a Course Sync: the web service steps of docs/REMOTE_SETUP.md in one go.
 *
 * Choose the course or category the sync account may read, see what will change, confirm, and get one setup code to
 * paste into the other site's Course Sync block. The token is shown on the page that answers the confirmation and
 * nowhere else: it is not put in a link, the session or a log.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use block_coursesync\form\source_setup_form;
use block_coursesync\local\source_setup;
use core\output\html_writer;

admin_externalpage_setup('block_coursesync_preparesource');

$pageurl = new moodle_url('/blocks/coursesync/preparesource.php');
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('preparetitle', 'block_coursesync'));
$PAGE->set_heading(get_string('preparetitle', 'block_coursesync'));

$confirm = optional_param('confirm', 0, PARAM_BOOL);
$form = new source_setup_form($pageurl);

/**
 * The hidden fields that carry the choices from the plan page to the confirmation.
 *
 * @param array $options
 * @return string
 */
function block_coursesync_prepare_hidden(array $options): string {
    $html = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);

    foreach (['scope', 'scopeid', 'username'] as $name) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $options[$name]]);
    }

    return $html;
}

if ($confirm) {
    // A real change, posted from the plan page: the sesskey is checked and a link cannot do it.
    require_sesskey();

    if (!data_submitted()) {
        throw new moodle_exception('invalidrequest');
    }

    $options = [
        'scope' => required_param('scope', PARAM_ALPHA),
        'scopeid' => required_param('scopeid', PARAM_INT),
        'username' => required_param('username', PARAM_USERNAME),
    ];

    $problem = source_setup::validate($options);

    if ($problem !== null) {
        throw new moodle_exception($problem, 'block_coursesync');
    }

    $result = source_setup::apply($options);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('prepareresulttitle', 'block_coursesync'));

    foreach ($result->problems as $key) {
        echo $OUTPUT->notification(get_string($key, 'block_coursesync', s($result->username)), 'warning', false);
    }

    echo $OUTPUT->notification(get_string('prepareresultdone', 'block_coursesync'), 'success', false);

    echo html_writer::tag('p', get_string('prepareresultcode', 'block_coursesync'));
    echo html_writer::tag('label', get_string('setupcodelabel', 'block_coursesync'), [
        'for' => 'coursesync-setupcode',
        'class' => 'visually-hidden',
    ]);
    echo html_writer::tag('textarea', s($result->code), [
        'id' => 'coursesync-setupcode',
        'name' => 'setupcode',
        'class' => 'form-control mb-2',
        'rows' => 5,
        'readonly' => 'readonly',
    ]);
    echo html_writer::tag('button', get_string('copytoclipboard'), [
        'type' => 'button',
        'class' => 'btn btn-primary mb-4',
        'data-action' => 'copytoclipboard',
        'data-clipboard-target' => '#coursesync-setupcode',
        'data-clipboard-success-message' => get_string('prepareresultcopied', 'block_coursesync'),
    ]);
    $PAGE->requires->js_amd_inline("require(['core/copy_to_clipboard']);");

    echo html_writer::tag('p', get_string('prepareresultsecret', 'block_coursesync'), ['class' => 'text-muted']);

    $summary = html_writer::tag('dt', get_string('prepareaccount', 'block_coursesync'))
        . html_writer::tag('dd', s($result->username))
        . html_writer::tag('dt', get_string('preparecoursefor', 'block_coursesync'))
        . html_writer::tag('dd', $result->course === ''
            ? get_string('prepareanycourse', 'block_coursesync')
            : s($result->course));
    echo html_writer::tag('dl', $summary, ['class' => 'row']);

    echo html_writer::tag('p', get_string('prepareresultnext', 'block_coursesync'));
    echo html_writer::link(
        new moodle_url('/admin/settings.php', ['section' => 'blocksettingcoursesync']),
        get_string('prepareresultsettings', 'block_coursesync'),
        ['class' => 'btn btn-secondary']
    );
    echo $OUTPUT->footer();
    exit;
}

if ($data = $form->get_data()) {
    $options = source_setup_form::options($data);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('prepareplantitle', 'block_coursesync'));
    echo html_writer::tag('p', get_string('prepareplanintro', 'block_coursesync'));

    $items = '';
    $blocked = false;

    foreach (source_setup::plan($options) as $step) {
        $blocked = $blocked || $step['state'] === source_setup::STATE_BLOCKED;
        $icon = ['done' => '✔', 'todo' => '＋', 'blocked' => '✖'][$step['state']];
        $items .= html_writer::tag(
            'li',
            html_writer::tag('span', $icon, ['class' => 'me-2', 'aria-hidden' => 'true'])
                . get_string('prepare_' . $step['key'] . '_' . $step['state'], 'block_coursesync', $step['a']),
            ['class' => 'list-group-item']
        );
    }

    echo html_writer::tag('ul', $items, ['class' => 'list-group mb-3']);
    echo html_writer::tag('p', get_string('prepareplannotshared', 'block_coursesync'), ['class' => 'text-muted']);

    if ($blocked) {
        echo $OUTPUT->notification(get_string('prepareplanblocked', 'block_coursesync'), 'error', false);
    } else {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false)]);
        echo block_coursesync_prepare_hidden($options);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 1]);
        echo html_writer::tag('button', get_string('prepareconfirm', 'block_coursesync'), [
            'type' => 'submit',
            'class' => 'btn btn-primary me-2',
        ]);
        echo html_writer::link($pageurl, get_string('cancel'), ['class' => 'btn btn-secondary']);
        echo html_writer::end_tag('form');
    }

    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('preparetitle', 'block_coursesync'));
echo html_writer::tag('p', get_string('prepareintro', 'block_coursesync'));
echo $OUTPUT->notification(get_string('preparemanualhint', 'block_coursesync'), 'info', false);
$form->display();
echo $OUTPUT->footer();
