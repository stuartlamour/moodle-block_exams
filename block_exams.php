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

use core_course\external\course_summary_exporter;
use local_sitsgradepush\manager as sitsmanager;

/**
 * Block definition class for the block_exams plugin.
 *
 * @package   block_exams
 * @copyright 2025 Stuart Lamour
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_exams extends block_base {

    /**
     * Initialises the block.
     *
     * @return void
     */
    public function init() {
    $this->title = get_string('pluginname', 'block_exams');
    }

    /**
     * Gets the block settings.
     *
     */
    public function specialization() {
        $this->title = "Exams";
    }

    /**
     * Gets the block contents.
     *
     * @return stdClass - the block content.
     */
    public function get_content(): stdClass {
        global $OUTPUT;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->footer = '';

        $template = new stdClass();
        $template->exams = $this->get_exams_sits();

        // Hide the block when no exams.
        if (!$template->exams) {
            return $this->content;
        }

        // Render from template.
        $this->content->text = $OUTPUT->render_from_template('block_exams/content', $template);

        return $this->content;
    }

    /**
     * Get the exams from sits for a user.
     *
     * @return array - the block content.
     */
    public function get_exams_sits(): array {
        global $USER;
        $exams = [];
        $courseimages = [];

        $sitsmanager = sitsmanager::get_manager();
        $courseexams = $sitsmanager->get_student_exams($USER->id, 7);
        $courseexams = array_map(function($examdata) {
            return (object)$examdata;
        }, $courseexams);

        foreach ($courseexams as $exam) {
            // If not in cache, get the course image.
            if (!array_key_exists($exam->courseid, $courseimages)) {
                $courseimages[$exam->courseid] = course_summary_exporter::get_course_image((object)['id' => $exam->courseid]);
            }
           $exam->courseimage = $courseimages[$exam->courseid];

            // NOTE - No exams should have same open time, or something is very wrong.
            $exams[$exam->timeopen] = $this->get_exam($exam);
        }

        // Sort exams by timeopen.
        if ($exams) {
            ksort($exams);
        }

        return array_values($exams);
    }

    /**
     * User exam data for mustache.
     *
     * @param stdClass $courseexam - the course exam data.
     * @return stdClass - mustache data.
     */
    public function get_exam($exam): stdClass {
        global $USER, $DB;

        $template = new stdClass();
        $template->coursename = $exam->coursename;
        $template->img = $exam->courseimage;
        $template->name = $exam->name;
        $template->url = new moodle_url('/mod/quiz/view.php', ['id' => $exam->cmid]);

        // Custom date format including day (userdate strftimedatetime does not have this).
        $timeopen = new DateTime();
        $timeopen->setTimestamp($exam->timeopen);
        $template->timeopen = $timeopen->format("l dS M · g:ia");

        // Add a 'today' flag to the template if the exam is today.
        $today = new DateTime('today');
        if ($timeopen->format('Y-m-d') == $today->format('Y-m-d')) {
            $template->today = true;
        }

        $template->duration = format_time($exam->timelimit);

        return $template;
    }

    /**
     * Defines on which pages this block can be added.
     *
     * @return array of the pages where the block can be added.
     */
    public function applicable_formats(): array {
        return [
            'admin' => false,
            'site-index' => false,
            'course-view' => false,
            'mod' => false,
            'my' => true,
        ];
    }

    /**
     * Defines if the block can be added multiple times.
     *
     * @return bool.
     */
    public function instance_allow_multiple(): bool {
        return false;
    }

    /**
     * Defines if the has config.
     *
     * @return bool.
     */
    public function has_config(): bool {
        return false;
    }
}
