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
 * English strings for Question Practice
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowwrongonly'] = 'Allow practising previously incorrect questions';
$string['allowwrongonly_help'] = 'When enabled, students who have already attempted this activity can choose to start a session containing only questions they most recently answered incorrectly. Not available when a category path is enabled.';
$string['answered'] = 'Answered';
$string['atleastonecategory'] = 'At least one category must be selected';
$string['attemptprogress'] = 'Your progress';
$string['backtosummary'] = 'Back to session summary';
$string['backurl'] = 'Go back to main page';
$string['bankcourse'] = 'Course';
$string['bankcourse_help'] = 'The course whose question banks are shown below. Other courses are listed if they have question banks you may use.

Changing the course does not lose anything you have selected: question banks with selected categories stay in the list, with the name of their course.';
$string['bankcoursenone'] = 'This course has no question banks. To use questions from another course, choose it above.';
$string['bankcourseoption'] = '{$a->course} ({$a->count} bank)';
$string['bankcourseoptions'] = '{$a->course} ({$a->count} banks)';
$string['bankcourseshow'] = 'Show question banks';
$string['behaviour'] = 'Behaviour';
$string['behaviourandcategories'] = 'Behaviour and categories';
$string['behaviours'] = 'Behaviours';
$string['cannotattempt'] = 'You do not have permission to practise in this activity.';
$string['categories'] = 'Categories';
$string['categoriescovered'] = 'Categories covered';
$string['category'] = 'Category';
$string['categorybranch'] = 'Select';
$string['categorybranchall'] = 'This and all inside';
$string['categorybranchclear'] = 'Clear this and all inside';
$string['categorybranchcount'] = '{$a->selected} of {$a->total} selected inside';
$string['categorybranchfor'] = 'Select categories in {$a}';
$string['categorybranchinside'] = 'All inside, not this one';
$string['categorybreakdown'] = 'Score by category';
$string['categoryclearall'] = 'Clear all';
$string['categoryclearmatches'] = 'Clear matches';
$string['categorycounttotal'] = '{$a->count}, {$a->total} in total';
$string['categoryfilter'] = 'Filter categories';
$string['categoryfilternone'] = 'No categories match.';
$string['categoryname'] = 'Category name';
$string['categoryselect'] = 'Categories';
$string['categoryselect_help'] = 'Select from question categories. The number shows the count of questions available';
$string['categoryselectall'] = 'Select all';
$string['categoryselected'] = 'Topic Selected';
$string['categoryselectmatches'] = 'Select matches';
$string['categorytotal'] = '{$a->selected} of {$a->total} categories selected.';
$string['categorytotalother'] = '{$a} selected in other question banks.';
$string['confetti'] = 'Throw confetti when a stage is passed';
$string['confetti_help'] = 'The confetti thrown when a student practising on the category path reaches a stage\'s target and moves on. It is not thrown for students whose device asks for reduced motion. This needs the Confetti plugin (local_confetti).';
$string['confettinone'] = 'No confetti';
$string['confettitext'] = 'Confetti text';
$string['confettitext_help'] = 'The text or emoji to throw, for example ⭐ or Well done! If it is empty, ordinary confetti is thrown.';
$string['continueurl'] = 'Continue last session';
$string['continueurl_desc'] = 'Resume the session you left unfinished.';
$string['correct'] = 'Correct';
$string['createsessions'] = 'Create a new session';
$string['createurl'] = 'Create a new session';
$string['createurl_desc'] = 'Pick topics and question types, then start practising.';
$string['currentcategory'] = 'Category: {$a}';
$string['error:atleastonecategory'] = 'At least one category must be selected';
$string['gradeaverage'] = 'Average of all sessions';
$string['gradehighest'] = 'Highest session';
$string['gradelatest'] = 'Latest session';
$string['grademethod'] = 'Grading method';
$string['grademethod_help'] = 'How each student\'s grade is worked out. It updates as they practise.

* Highest session: the student\'s best session score.
* Average of all sessions: all the marks the student has earned divided by all the marks available, so a long session counts for more than a short one.
* Latest session: the score of the student\'s most recent session.
* Path progress: the share of the category path stages the student has completed. Reaching the final stage counts as completing it. Only available in category path mode.

Sessions still in progress count towards the grade.';
$string['grademinquestions'] = 'Minimum questions per session';
$string['grademinquestions_help'] = 'A session counts towards the grade only once the student has answered at least this many questions in it. This stops one easy question giving a full grade. 0 means every session counts.

Leave it empty to use 10, or the number of questions the activity can offer if that is fewer.

This does not apply to path progress, where each stage has its own minimum.';
$string['grademinquestionsinvalid'] = 'Enter a whole number of 0 or more, or leave it empty.';
$string['grademinquestionsmorethanavailable'] = 'The minimum questions per session ({$a->min}) is more than the {$a->available} questions this activity can offer, so no session will count towards the grade until more questions are added.';
$string['gradepath'] = 'Path progress';
$string['gradepathneedspathmode'] = 'Path progress can only be used when category path mode is on.';
$string['gradescalenotsupported'] = 'Scales are not supported. Use points.';
$string['hiddencategories'] = 'Selected categories not shown here, because you do not have access to their question bank: {$a}. They are kept when you save.';
$string['marksobtained'] = 'Marks obtained';
$string['modulename'] = 'Question Practice';
$string['modulename_help'] = 'Create settings for students to practice standard Moodle question types';
$string['modulename_link'] = 'Question_practice_module';
$string['modulenameplural'] = 'Question Practices';
$string['nextquestion'] = 'View next question';
$string['nocategoriescovered'] = 'No questions have been attempted in this session.';
$string['nocategoriesselected'] = 'You must select at least one category';
$string['nomorequestions'] = 'Sorry, no more questions to display. Try a different category';
$string['noofquestionsright'] = 'No. of questions right';
$string['noofquestionsviewed'] = 'No. of Questions viewed';
$string['nopermission'] = 'You do not have permission to view this';
$string['noquestionbanks'] = 'No question banks/categories found';
$string['noquestionsanswered'] = 'No questions have been answered in this session yet.';
$string['normalpractice'] = 'Normal Practice';
$string['onachieve_gotocategory'] = 'Go to category';
$string['onachieve_nextstage'] = 'Move to next stage';
$string['onachieve_stay'] = 'Stay on this stage';
$string['onlyincorrect'] = 'Only give me questions I previously got wrong';
$string['pastsessions'] = 'Past Sessions';
$string['pathaddstage'] = 'Add stage';
$string['pathduplicatecategory'] = 'Category "{$a}" is used in more than one stage';
$string['pathhistory'] = 'Stages completed';
$string['pathhistorycompleted'] = 'Completed';
$string['pathhistorycurrent'] = 'Now on stage {$a->stage}: {$a->category}';
$string['pathhistoryitem'] = 'Stage {$a->stage}: {$a->category}, {$a->score}% from {$a->answered} answers ({$a->date})';
$string['pathhistorynewstage'] = 'New stage';
$string['pathmode'] = 'Enable category path';
$string['pathmode_help'] = 'When enabled, students work through the categories below in order. Each stage can require a target percentage score before the next stage unlocks. When disabled, students can freely choose among any of the selected categories, as normal.';
$string['pathmovedown'] = '↓ Move down';
$string['pathmovedownstage'] = 'Move stage {$a} down';
$string['pathmoveup'] = '↑ Move up';
$string['pathmoveupstage'] = 'Move stage {$a} up';
$string['pathquestionneeded'] = '1 more answer needed to move on';
$string['pathquestionsneeded'] = '{$a} more answers needed to move on';
$string['pathremovestage'] = 'Remove stage {$a}';
$string['pathstage'] = 'Stage {$a}';
$string['pathstagecategory'] = 'Stage {$a} category';
$string['pathstagecategoryempty'] = 'This category has no questions of its own. Choose one of the categories inside it.';
$string['pathstagecategorynone'] = 'No category selected';
$string['pathstagecategoryoption'] = '{$a->name} ({$a->count}) — {$a->path}';
$string['pathstagecategoryrequired'] = 'Choose a category for this stage, or remove the stage.';
$string['pathstagecategorysearch'] = 'Search categories';
$string['pathstagecolumn'] = 'Stage';
$string['pathstagefinal'] = 'Final stage: students keep practising this category. There is no target, as there is no further stage to move on to.';
$string['pathstagegotocategory'] = 'Stage {$a} category to go to';
$string['pathstagegotocategorychoose'] = 'Choose a category from this path';
$string['pathstagegotocategoryhelp'] = 'Category to go to';
$string['pathstagegotocategoryhelp_help'] = 'The stage a student moves to on reaching this stage\'s target, chosen by its category. It must be the category of another stage in this path, earlier or later. The student\'s score starts again at zero on that stage, and that stage\'s own target and "when target reached" setting then apply.';
$string['pathstagegotocategoryinvalid'] = 'Stage {$a}: choose the category of another stage in this path';
$string['pathstageminquestions'] = 'Stage {$a} minimum questions answered';
$string['pathstageminquestionshelp'] = 'Minimum questions answered';
$string['pathstageminquestionshelp_help'] = 'The number of questions a student must answer on this stage before reaching the target can move them on. Use it to stop a lucky first answer from ending the stage early. 0 means no minimum.';
$string['pathstageminquestionsinvalid'] = 'Stage {$a}: the minimum number of questions cannot be negative';
$string['pathstagemissingcategory'] = 'Stage {$a}: select a category';
$string['pathstageofstages'] = 'Stage {$a->stage} of {$a->total}';
$string['pathstageonachieve'] = 'Stage {$a} when target reached';
$string['pathstagerequired'] = 'At least one stage is required for a category path';
$string['pathstagescore'] = 'Stage score: {$a}%';
$string['pathstagescoretarget'] = 'Stage score: {$a->score}% (target {$a->target}%)';
$string['pathstagestatus'] = 'Stage {$a->stage} of {$a->total}: {$a->category}';
$string['pathstagetarget'] = 'Stage {$a} target to advance (%)';
$string['pathstagetargethelp'] = 'Target to advance';
$string['pathstagetargethelp_help'] = 'The score a student needs on this stage to move on. The score is the marks they have earned as a percentage of the marks available, across every question they have answered in this stage. It starts again at zero on each new stage.

The score is checked after every answer, so without a minimum a target can be met early: with a target of 50%, a correct first answer (100%) moves the student on straight away. Set a minimum number of questions answered to prevent this.';
$string['pathstagetargetrequired'] = 'Stage {$a}: enter a target percentage, or set "when target reached" to stay on this stage';
$string['pathtargetunlocked'] = 'You have reached the target for this stage. Now on stage {$a->stage} of {$a->total}: {$a->category}.';
$string['percentage'] = 'Percentage';
$string['pluginadministration'] = 'Question Practice administration';
$string['pluginname'] = 'Question Practice';
$string['pluginname_help'] = 'The Question Practice activity enables a teacher to create instances comprising questions of various types. The practice created by teacher can
 is later used by students in their own way to analyze their learning.';
$string['practicedate'] = 'Practice Date';
$string['practicesession'] = 'Practice Session';
$string['privacy:metadata:core_question'] = 'The questions in each practice session, and the answers given to them, are stored by the question subsystem.';
$string['privacy:metadata:qpractice_path_history'] = 'Each stage of a category path a student has completed.';
$string['privacy:metadata:qpractice_path_history:categoryid'] = 'The question category of the completed stage.';
$string['privacy:metadata:qpractice_path_history:qpracticeid'] = 'The ID of the Question Practice activity.';
$string['privacy:metadata:qpractice_path_history:sortorder'] = 'The position of the completed stage in the path.';
$string['privacy:metadata:qpractice_path_history:stageanswered'] = 'Questions answered on the stage.';
$string['privacy:metadata:qpractice_path_history:stagecorrect'] = 'Marks obtained on the stage.';
$string['privacy:metadata:qpractice_path_history:stagetotal'] = 'Marks available on the stage.';
$string['privacy:metadata:qpractice_path_history:timecompleted'] = 'The time the stage was completed.';
$string['privacy:metadata:qpractice_path_history:userid'] = 'The ID of the user.';
$string['privacy:metadata:qpractice_session'] = 'Information about each practice session a user has taken.';
$string['privacy:metadata:qpractice_session:marksobtained'] = 'Marks obtained in the session.';
$string['privacy:metadata:qpractice_session:practicedate'] = 'The time the session was started.';
$string['privacy:metadata:qpractice_session:qpracticeid'] = 'The ID of the Question Practice activity.';
$string['privacy:metadata:qpractice_session:questionsanswered'] = 'Questions answered and marked in the session.';
$string['privacy:metadata:qpractice_session:totalmarks'] = 'Marks available in the session.';
$string['privacy:metadata:qpractice_session:totalnoofquestions'] = 'Questions viewed in the session.';
$string['privacy:metadata:qpractice_session:userid'] = 'The ID of the user.';
$string['privacy:metadata:qpractice_session_cats'] = 'The question categories chosen for each practice session.';
$string['privacy:metadata:qpractice_session_cats:category'] = 'The ID of the question category.';
$string['privacy:metadata:qpractice_session_cats:session'] = 'The ID of the practice session.';
$string['privacy:metadata:qpractice_user_path_progress'] = 'Information about how far a student has progressed through a category path.';
$string['privacy:metadata:qpractice_user_path_progress:categoryid'] = 'The question category of the stage the user has currently reached.';
$string['privacy:metadata:qpractice_user_path_progress:currentsortorder'] = 'The position of the stage the user has currently reached.';
$string['privacy:metadata:qpractice_user_path_progress:qpracticeid'] = 'The ID of the Question Practice activity.';
$string['privacy:metadata:qpractice_user_path_progress:stageanswered'] = 'Questions answered so far on the current stage.';
$string['privacy:metadata:qpractice_user_path_progress:stagecorrect'] = 'Marks obtained so far on the current stage.';
$string['privacy:metadata:qpractice_user_path_progress:stagetotal'] = 'Marks available so far on the current stage.';
$string['privacy:metadata:qpractice_user_path_progress:timemodified'] = 'The time the progress was last updated.';
$string['privacy:metadata:qpractice_user_path_progress:userid'] = 'The ID of the user.';
$string['qpractice'] = 'Qpractice';
$string['qpractice:addinstance'] = 'Add a Question Practice instance';
$string['qpractice:attempt'] = 'Attempt a Question Practice session';
$string['qpractice:view'] = 'View a Question Practice session';
$string['qpractice:viewallreports'] = 'View all Question Practice reports';
$string['qpractice:viewmyreport'] = 'View my Question Practice report';
$string['qpractice_categories'] = 'Qpractice categories';
$string['qpractice_session_categories'] = 'Qpractice session categories';
$string['qpractice_sessions'] = 'Qpractice sessions';
$string['qpracticebehaviour'] = 'Question Behaviour ';
$string['qpracticefieldset'] = 'Custom example fieldset';
$string['qpracticename'] = 'Question Practice name';
$string['qpracticename_help'] = 'This is the name that will show on the course';
$string['qpracticeset'] = 'Select any one type of Practice';
$string['questionbank'] = 'Question bank';
$string['questionbankincourse'] = '{$a->name} — {$a->course}';
$string['questioncount'] = 'Questions attempted';
$string['reporturl'] = 'Show Past Sessions';
$string['reporturl_desc'] = 'Review your previous sessions and scores.';
$string['reporturlall_desc'] = 'Review the sessions and scores of everyone who has practised here.';
$string['resumepractice'] = 'Resume Practice';
$string['score'] = 'Marks Obtained';
$string['selectcategories'] = 'Select categories';
$string['selectonebehaviourerror'] = 'You must select at least one behaviour';
$string['sessionfinished'] = 'Finished';
$string['sessionid'] = 'sessionid';
$string['sessioninprogress'] = 'In progress';
$string['sessionsummary'] = 'Session summary';
$string['setuppractice'] = 'Setup Practice';
$string['setuppractice_help'] = 'Choose what to practise, then select "Start Practice".

* **Category**: the topics your questions come from. If you can choose, select at least one.
* **Behaviour**: how you answer questions and when you get feedback, for example straight after each answer, or with hints and another try.
* **Only give me questions I previously got wrong**: shown if this activity allows it and you have questions to try again.

Starting a new session finishes any session you still have in progress in this activity.';
$string['shareofquestions'] = 'Share of questions';
$string['showpathhistory'] = 'Show completed stages';
$string['showpathhistory_help'] = 'When enabled, students practising on the category path see a list of every stage they have completed, with the score they reached on each, as well as their current stage. When disabled, they see only their current stage.';
$string['startpractice'] = 'Start Practice';
$string['stoppractice'] = 'Stop practice';
$string['submitandfinish'] = 'Submit and Finish Practice';
$string['systemcontext'] = 'System context';
$string['systemcontext_text'] = 'Show Questions avilable site wide';
$string['timeelapsed'] = 'Time';
$string['timegoalset'] = 'Time/Goal Set';
$string['topcategory'] = 'Top category';
$string['total'] = 'Total';
$string['totalmarks'] = 'Total marks obtained';
$string['totalnoofquestions'] = 'No of questions viewed';
$string['totalnoofquestionsright'] = 'No of questions right';
$string['totalquestions'] = 'Total questions attempted';
$string['typeofpractice'] = 'Type of Practice';
$string['viewdetails'] = 'View details';
$string['viewpastsessions'] = 'View categories covered';
$string['viewurl'] = 'No Records exist';
