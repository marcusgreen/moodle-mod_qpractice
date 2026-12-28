### Moodle Question practice Next release

Lint fixes to styles.css

Gradebook integration. An activity can have a maximum grade (points only), worked out
from the highest session, the average of all sessions (weighted by marks), the latest
session, or category path progress. A minimum number of questions per session stops
short sessions counting. "Receive a grade" and "Receive a passing grade" completion
work with it. Existing activities stay ungraded.

New path mode option "Throw confetti when a stage is passed", in a style chosen for each
activity, with a preview. The confetti is thrown by the optional local_confetti plugin, as in
qtype_brickbuild, and is not shown when the device is set to reduce motion. Without
local_confetti no confetti is thrown. Activities that had confetti turned on keep the realistic
style they had. The bundled copy of canvas-confetti is gone.

With "Show completed stages" on, the list now ends with the stage the student is on, marked
"New stage" until they answer a question on it.

When an activity offers only one behaviour, the start session form shows it as text instead
of a dropdown with one choice.

Fixed: the answer submitted with "View next question" was lost under deferred feedback.
Fixed: finishing a session counted an unanswered last question as wrong, and counted the
last question again if the finish was submitted twice.
Fixed: reordering or removing category path stages moved students who had started the path
to a different category. They now follow the category they were on.
Fixed: deleting an activity or a user's data left the students' answers in the database. The
upgrade permanently deletes answers left behind in this way.

### Moodle Question practice 1.4 October 2025

This is the first update to the Moodle plugins database since 2016 and the functionality may have changed unexpectdly.

It is now has a setting to configure multiple question categories to be selected by a user making an attempt.

Updated to be compatible with Moodle v5 Migrated to use mustache and a Moodle 4.x style report

### Moodle Question Practice 1.3 Changes June 2019
- Added a top category of questions for instance setting. Thanks to Steve Gallagher and Scott Hallman for feedback on this.
- Codechecker and PHPDoc Check conformance

### Moodle Question Practice 1.2 Changes Nov 2016
 - Fixed parameters in question_extend_settings_navigation, essential to make menu work in MDL3.2
 - Removed display of empty question categories in the questions dropdown (startattempt.php)
 - Deleted functions to do with scales that were never implemented
 - Tweaks to conform with codechecker suggestions https://moodle.org/plugins/local_codechecker
 - Created 1 phpUnit test and 1 behat test, will create more of both in the future


### Moodle Question Practice 1.1 Changes Mar 2016
- Creation of new icon more inline with other Moodle activity icons
- Creation of event classes for logging instead of add_to_log
- Added FEATURE_USES_QUESTIONS as warning was thrown during backup
- Reformatted code based on results of code_checker plugin
- If a category is deleted from db jump out of loop when displaying previous sessions
- Only show past sessions link if past sessions exist
- Code to ensure jquery initialisation e.g in gapfill and ordering 3rd party questions
- Replaced deprecatied function call add_intro_editor with standard_intro_elements
- Replaced save_questionss_usage_by_activity with inline code to avoid exception message





