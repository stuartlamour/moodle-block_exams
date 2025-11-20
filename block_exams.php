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
use local_assess_type\assess_type;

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
        $template->exams = $this->get_exams();

        // Hide the block when no exams.
        if (!$template->exams) {
            return $this->content;
        }

        // Render from template.
        $this->content->text = $OUTPUT->render_from_template('block_exams/content', $template);

        return $this->content;
    }

    /**
     * Gets the user exams.
     * // TODO - this is just fake data to test ui.
     *
     * @return array - the block content.
     */
    public function get_exams(): array {
        global $USER;
        $exams = [];

        // TODO - MOCK DATA.
        // This will be something from sits, but using summative from local_assess_type for now.
        // NOTE - I'm not sure how much of this code will be useful once we have the sits intigration.

        // Get user active courses.
        $fields = ['id', 'fullname', 'visible'];
        // TODO - only this academic year form ucl setting.
        $courses = enrol_get_users_courses($USER->id, true, $fields);
        foreach ($courses as $course) {
            // Filter out not visible.
            if ($course->visible) {
                // Course object for mustache.
                $courseobject = new stdClass();
                $courseobject->id = $course->id;
                $courseobject->fullname = $course->fullname;

                // TODO - MOCK DATA.
                // This will be something from sits, but using summative from local_assess_type for now.
                // NOTE - I'm not sure how much of this code will be useful once we have the sits intigration.

                // Get mod ids for a course.
                $modinfo = get_fast_modinfo($course->id, $USER->id);
                $mods = $modinfo->get_cms();

                // Quiz mod ids - visible and with timeopen today to +7 days.
                $quizids = [];
                foreach ($mods as $mod) {
                    if ($mod->modname === 'quiz' && $mod->visible) {
                        // Only quizes with open time in next 7 days.
                        if (isset($mod->customdata['timeopen'])) {
                            // TODO - messy, clean up.
                            $examstart = (int)$mod->customdata['timeopen'];
                            if ($examstart >= strtotime('today')
                                && $examstart < strtotime('+7 days', strtotime('today'))
                                ) {
                                $quizids[] = $mod->id;
                            }
                        }
                    }
                }

                // TODO - MOCK DATA.
                // This will be something from sits, but using summative from local_assess_type for now.
                $courseexams = assess_type::get_assess_type_records_by_courseid($course->id, "1");

                // Only exams where cmid in quizids.
                foreach ($courseexams as $courseexam) {
                    if (in_array($courseexam->cmid, $quizids)) {
                        $mod = $modinfo->get_cm($courseexam->cmid);
                        // TODO - make this better - index should always be unique.
                        // NOTE - This is nasty but no exams should have same open time, or something is very wrong.
                        $exams[$mod->customdata['timeopen']] = $this->get_exam($mod, $courseobject);
                    }
                }
            }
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
     * @param cm_info $mod The course module object (cm).
     * @param stdClass $courseobject The course object.
     * @return stdClass - mustache data.
     */
    public function get_exam(cm_info $mod, stdClass $courseobject): stdClass {
        global $USER, $DB;

        $template = new stdClass();
        $template->coursename = $courseobject->fullname;
        $template->img = course_summary_exporter::get_course_image($courseobject);
        $template->name = $mod->name;
        $template->url = new moodle_url('/mod/quiz/view.php', ['id' => $mod->id]);
        // Custom date format including day (userdate strftimedatetime does not have this).
        // Note - only mods with timeopen get passed to get_exam.
        $timeopen = new DateTime();
        $timeopen->setTimestamp($mod->customdata['timeopen']);
        $template->timeopen = $timeopen->format("l dS M · g:ia");

        // Add a 'today' flag to the template if the exam is today.
        $today = new DateTime('today');
        if ($timeopen->format('Y-m-d') == $today->format('Y-m-d')) {
            $template->today = true;
        }

        // Timelimit override for user.
        // TODO - is there a core function for this?
        // TODO - check with Alex about groups.
        // TODO - check with Alex that duration gets the override from SITS, not timeclose.
        $override = $DB->get_record('quiz_overrides', ['quiz' => $mod->instance, 'userid' => $USER->id], 'timelimit');
        if (isset($override->timelimit)) {
            $template->duration = format_time($override->timelimit);
        } else {
            // Default timelimit for quiz.
            // TODO - is there a core function for this?
            $quiz = $DB->get_record('quiz', ['id' => $mod->instance], 'timelimit', MUST_EXIST);
            if ($quiz->timelimit > 0) {
                $template->duration = format_time($quiz->timelimit);
            }
        }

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
