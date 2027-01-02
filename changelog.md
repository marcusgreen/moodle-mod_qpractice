### Unreleased

- The Recent activity block no longer causes an error in courses with a Question Practice activity.
  Thanks to Nick Phillips.
- The page for starting a session has a help button explaining the choices on it.
- That page lists each category on its own line, in a box that scrolls when the list is long, and
  no longer offers "Start Practice" when there are no categories to practise.
- Answers are shuffled when the question is set to shuffle them. They were always shown in the
  order they were written.
- The first answer to a "Select one" question is no longer hidden on recent Moodle versions.
- The settings form shows only the current course's question banks, with a drop-down to choose
  another course, so it loads faster on sites with many shared question banks. Banks already
  in use are always shown.
- Saving an activity no longer removes categories from question banks the teacher cannot use.
- Choosing categories on the settings form is easier: select a category with everything inside
  it, only what is inside it, or a whole question bank, and filter categories by name.
- A category with others inside it shows the total number of questions, as well as its own, on
  the settings form. The question bank drop-down shows the total for each bank.
- In a category path, "Category to go to" lists only the categories of the other stages. This
  also makes the settings form much smaller on sites with many question categories.
- Students choosing categories for a session can tick "Select all".
- "Select all / none" is replaced by "Select all" and "Clear all". It used to swap ticked and
  unticked categories, including those in question banks that were not shown.

### Moodle Question practice 2.0.0 Dec 2026

Requires Moodle 5.2.

New features
- Category path: students work through question categories in stages, moving on when they reach
  a target score. Optionally show completed stages, and throw confetti when a stage is passed
  (needs the local_confetti plugin).
- Grades: send a grade to the gradebook from the highest, average or latest session, or from
  category path progress. Existing activities stay ungraded.
- Students can practise only the questions they previously got wrong, if the activity allows it.
- Progress is shown during a session, and the session summary has a score for each category.
- Activities can be backed up, restored and duplicated with their categories and student data.
- Moodle Playground demo, with a "Preview in Moodle Playground" badge in the readme.

Changes
- Students see only their own past sessions. Teachers see everyone's.
- Teachers no longer see "Create a new session" unless they have permission to practise.
- A session finishes when there are no more questions.

Fixes
- The last answer in a session is always counted, and only once.
- Deleting an activity or a user's data also deletes the students' answers. Upgrading
  permanently deletes answers left behind by earlier deletions.
- The privacy export includes the categories and answers of each session.

### Moodle Question practice 1.5 Apr 2026

Confirmed compatibility with Moodle 5.2
Fixed mod_form.php get_categories() which used hardcoded module id.
Moved from deprecated question_categories constructor to question_categories.

### Moodle Question practice 1.4 Oct 2025

This is the first update to the Moodle plugins database since 2016 and the functionality may have changed unexpectdly.

It is now has a setting to configure multiple question categories to be selected by a user making an attempt.

Updated to be compatible with Moodle v5 Migrated to use mustache and a Moodle 4.x style report

### Moodle Question Practice 1.3 Changes Jun 2019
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
