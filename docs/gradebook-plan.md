# Plan: Gradebook integration

Roadmap item: support `FEATURE_GRADE_HAS_GRADE`. The grade can be the best score, the average, or category path progress.

## Goal

A teacher can give a qpractice activity a maximum grade and choose how it is worked out. Students' grades go to the gradebook and update as they practise. Activities with no grade (the default, and every existing activity) work exactly as they do now.

## Grading methods

Grades are points only; scales are not supported.

All score methods use `qpractice_session.marksobtained / totalmarks`. A session counts only if `totalmarks > 0` and it has at least `grademinquestions` answered questions. Marks are added after each answer in `attempt.php`, so the grade can update after each answer. In-progress sessions count too (decided): `attempt.php` "finish" never sets `status = 'finished'`, so many sessions stay `inprogress`.

| Constant | Value | Grade fraction |
|---|---|---|
| `QPRACTICE_GRADE_HIGHEST` | 1 | Best single session: `MAX(marksobtained / totalmarks)` |
| `QPRACTICE_GRADE_AVERAGE` | 2 | All sessions weighted by marks: `SUM(marksobtained) / SUM(totalmarks)` |
| `QPRACTICE_GRADE_LATEST` | 3 | Most recent session that counts |
| `QPRACTICE_GRADE_PATH` | 4 | Category path progress (path mode only) |

Grade = fraction × `qpractice.grade`. Return null when the student has no sessions with marks, so the gradebook shows "-" and not 0.

**Why the average is weighted:** a mean of session percentages would let a one-question session at 100% count as much as a 40-question session. Weighting by marks avoids that and is one SQL aggregate.

### Minimum questions for a session to count

Without a minimum, one easy question gives 100% under "highest". This ships in v1 as `grademinquestions`.

- It applies to the highest, average and latest methods. Path progress ignores it, because each stage has its own `minquestions`.
- **Default:** `min(10, N)`, where N is the number of questions the activity can serve. A small bank cannot then set a minimum that nobody can reach.
  - Free-choice mode: N is the questions in the `qpractice_categories` categories, including subcategories (`get_available_questions_from_categories()`).
  - Path mode: N is the questions in all the path stage categories.
- **How the default is set:** the field may be left empty in the form. On save, `qpractice_add_instance()` and `qpractice_update_instance()` turn an empty value into the default, computed from the categories just saved. For an existing activity, `data_preprocessing()` shows the stored value.
- **Validation:** an integer of 0 or more. 0 means every session counts. Show a warning, not an error, if the value is more than N.
- **Counting answered questions:** `totalnoofquestions` counts questions *viewed*, which includes the current unanswered slot. Add a session field `questionsanswered` and add 1 to it where marks are added: in `attempt.php` "next" and in `summary.php` "finish" when a slot is graded. The upgrade fills it for old sessions from `totalnoofquestions`, minus 1 for `inprogress` sessions.

### Path progress

Stages are in `qpractice_category_path`. Completed stages are in `qpractice_path_history`. The current stage is in `qpractice_user_path_progress`.

- `completed` = number of distinct `sortorder` values in history for this user. Distinct, because "go to category" can complete a stage more than once.
- The final stage (its `targetpercent` is null) can never be "completed", so it counts as done once the student reaches it (`currentsortorder` = last stage's sortorder). This was decided.
- Stages set to `stay` never advance, so a student on one stops gaining progress there. That is the intended behaviour.
- fraction = `min(1, (completed + reachedfinal) / count(stages))`.

Add a helper `qpractice_get_path_progress_fraction(int $qpracticeid, int $userid): ?float` to `locallib.php`, next to `qpractice_get_path_status()`.

## Changes

### 1. Schema (`db/install.xml`, `db/upgrade.php`, `version.php`)

Add to `qpractice`:
- `grade` number(10,5), NOT NULL, default 0. This is the name `standard_grading_coursemodule_elements()` expects. 0 means no grade item.
- `grademethod` int(2), NOT NULL, default 1.
- `grademinquestions` int(10), NOT NULL, default 0. The upgrade sets 0 for existing rows, so their sessions count the same as now.

Add to `qpractice_session`:
- `questionsanswered` int(10), NOT NULL, default 0. The upgrade fills it as described above.

Add an upgrade step and bump the version (`moodle-bump-version` skill). Existing rows get `grade = 0`, so no grade items are created and nothing changes for them.

### 2. `lib.php`

- `qpractice_supports()`: `FEATURE_GRADE_HAS_GRADE => true`, `FEATURE_GRADE_OUTCOMES => false`.
- `qpractice_grade_item_update(stdClass $qpractice, $grades = null)`: calls `grade_update('mod/qpractice', ...)` with `itemname`, `gradetype` (`GRADE_TYPE_VALUE` when grade > 0, `GRADE_TYPE_NONE` when 0), `grademax`, `grademin` 0, and handles `'reset'`.
- `qpractice_grade_item_delete(stdClass $qpractice)`.
- `qpractice_get_user_grades(stdClass $qpractice, int $userid = 0): array`: rawgrade per user, using the grade calculator.
- `qpractice_update_grades(stdClass $qpractice, int $userid = 0, bool $nullifnone = true)`: the standard pattern. With `$userid = 0` it regrades everyone.
- `qpractice_scale_used()` / `qpractice_scale_used_anywhere()`: return false, since grades are points only.
- `qpractice_add_instance()`: call `qpractice_grade_item_update()` after the insert.
- `qpractice_update_instance()`: call `qpractice_grade_item_update()`. If `grade`, `grademethod` or path stages changed, call `qpractice_update_grades($qpractice)` to regrade everyone.
- `qpractice_delete_instance()`: call `qpractice_grade_item_delete()`.
- Fix the `qpractice_supports()` docblock if needed.

### 3. Grade calculator (`classes/grade_calculator.php`, new)

`\mod_qpractice\grade_calculator`, with `get_fraction(stdClass $qpractice, int $userid): ?float` and `get_fractions(stdClass $qpractice): array` (userid => fraction). Each method is one grouped SQL query, so a regrade of the whole course does not run one query per user. Keeping it in its own class makes it easy to unit test.

### 4. Where grades are recalculated

| Place | Why |
|---|---|
| `attempt.php`, "next" branch, after `$transaction->allow_commit()` | Marks change on each answer, and path progress may advance |
| `summary.php`, "finish" branch | The last slot's marks and `questionsanswered` are added there |
| `qpractice_delete_attempt()` in `locallib.php` | Deleting a session must lower or remove the grade |
| `qpractice_update_instance()` | A change of method, max grade or path |

Recalculate one user only (`qpractice_update_grades($qpractice, $userid)`). Run it after commit, so a gradebook failure cannot roll back the student's answer.

Note: `summary.php` also adds the last slot's marks that `attempt.php` "next" may already have added (possible double count). Check this before trusting session marks as a grade source. Log it in `problems.md` or fix it as a step before this work.

### 5. `mod_form.php`

- Add `$this->standard_grading_coursemodule_elements();` before `standard_coursemodule_elements()`. This adds Grade, grade category and grade to pass.
- Points only: after that call, remove the scale option from the modgrade element (`grade[modgrade_type]`), or reject a scale in `validation()`. Check how core mods restrict this, for example `mod/lesson` and `mod/workshop` in `../moodle`.
- Add a `grademethod` select in the Grade section, with `hideIf('grademethod', 'grade[modgrade_type]', 'eq', 'none')`.
- Add a `grademinquestions` text field (PARAM_INT, may be empty). Hide it when there is no grade or the method is path progress. Its help text explains the default.
- Only offer the "Path progress" option when path mode is on. Use `hideIf` on that option, or check it in `validation()`: an error if `grademethod == QPRACTICE_GRADE_PATH` and `pathmode` is empty.
- Lang strings: `grademethod`, `grademethod_help`, `gradehighest`, `gradeaverage`, `gradelatest`, `gradepath`, `gradepathneedspathmode`, `grademinquestions`, `grademinquestions_help`, `grademinquestionsmorethanavailable`.

### 6. Completion

With `FEATURE_GRADE_HAS_GRADE` on, core adds "Receive a grade" and "Receive a passing grade" (`completionusegrade`, `completionpassgrade`). Core updates completion through `grade_grade` → `inform_grade_changed()`, so no plugin code is needed. Test it with grade to pass set.

### 7. Backup and restore

- Add `grade`, `grademethod` and `grademinquestions` to the `qpractice` nested element in `backup_qpractice_stepslib.php`, and `questionsanswered` to the session element. Restore copies them through `restore_qpractice_stepslib.php`.
- An old backup without these fields restores with the defaults (grade 0, so no grade item).
- Core backs up and restores grade items and user grades. Check that `restore_qpractice_activity_task` does not need anything more.

### 8. Course reset

The plugin has no `qpractice_reset_userdata()`. If reset is added later, it needs `qpractice_reset_gradebook()`. For now, record this as a gap.

### 9. Privacy

There is no new personal data table, and grades belong to `core_grades`. No provider change is needed. Run the `moodle-privacy-audit` skill to confirm.

### 10. Reports

Optional: show the calculated grade on the `report.php` and `report_by_category.php` pages, or as a report builder column. Leave this out of v1 unless it is cheap.

## Tests

PHPUnit, in a new `tests/grade_test.php` (`advanced_testcase`):
- Highest, average and latest with several sessions, including a session with `totalmarks = 0` and an in-progress session.
- `grademinquestions`: a session below the minimum is ignored, and 0 counts every session.
- The default minimum is `min(10, N)` in free-choice mode (including subcategories) and in path mode, and it is applied when the field is left empty.
- `questionsanswered` goes up on "next" and on "finish". The upgrade backfill is correct.
- Path progress: no history; one stage completed; final stage reached; "go to category" loop (counted once); stage set to stay.
- No sessions gives a null grade.
- `qpractice_update_grades()` writes to `grade_grades`, and the grade max is applied.
- Deleting a session recalculates the grade.
- Changing `grademethod` on update regrades all users.
- `grade = 0` creates no grade item, and existing behaviour is unchanged.
- Backup and restore keep `grade` and `grademethod` (extend `backup_restore_test.php`).
- Validation rejects path progress when path mode is off, and rejects a scale grade.

Behat, in `tests/behat/grading.feature`:
- The teacher sets max grade 10 and method Highest. The student answers questions. The teacher sees the grade in the grader report.
- Completion "receive a passing grade" is met.

Run phpcs (`moodle-codestyle` skill), `moodle-string-check`, and the CI checks from `.prompts/core/ci-validation.md`.

## Order of work

1. Check or fix the possible marks double count in `summary.php`.
2. Schema, upgrade (with the `questionsanswered` backfill) and version bump.
3. The grade calculator and its unit tests.
4. The `lib.php` grade API functions and the `supports` flag.
5. The form fields, validation and strings.
6. The `questionsanswered` counter and the recalculation hooks in `attempt.php`, `summary.php` and `qpractice_delete_attempt()`.
7. Backup and restore.
8. Behat, docs (`docs/userdocs.md`, `changelog.md`), and removing the item from the roadmap.

## Decisions

- Grades are points only. Scales are not supported.
- In-progress sessions count towards the grade.
- The final path stage counts as done when the student reaches it.
- `grademinquestions` ships in v1. If it is left empty, the default is `min(10, questions available)`.
- The average is weighted by marks: `SUM(marksobtained) / SUM(totalmarks)`.
- The latest session is offered as a method. It uses the most recent session that meets the minimum.
- The default minimum is a fixed 10, capped by the number of questions available.

## Open questions

None. The plan is ready to implement.
