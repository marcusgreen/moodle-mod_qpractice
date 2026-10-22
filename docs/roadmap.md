# Roadmap

Planned features for mod_qpractice.

## Time measurement

Track how long students spend on practice sessions. This could take two forms:

- **Time limit**: the teacher sets a target time for completing a session.
- **Session timer**: a timer records how long a student has been working on a session.

## Learning and practice

- **Spaced repetition**: show missed questions again after growing gaps (for example 1 day, 3 days, 1 week). This builds on the existing "practise previously incorrect questions" option.
- **Mastery threshold**: mark a category as mastered after a set number of correct answers in a row, then stop serving it.
- **Adaptive difficulty**: pick questions based on recent performance, weighting toward weak categories.
- **Even mix across categories**: when a student picks several categories, pick a category first (round-robin or at random), then a question from it. At present all the questions are pooled, so a large category crowds out a small one. No setting is needed. Do this before the per-category cap.
- **Session length**: let the teacher or student cap the number of questions per session. Design it together with the per-category cap below, as one group of settings.
- **Questions per category per session**: a teacher setting (0 = no limit). A category leaves the pool once it reaches the cap, and the session ends when every category is capped. This is for free-choice mode only and is hidden in path mode, where each stage's `minquestions` and target decide when to move on. If the cap makes `grademinquestions` impossible to reach, the form should warn, or the default minimum should take the cap into account.
- **Flag for review**: students flag questions to revisit later in a "flagged" mini-session.

## Grading and completion

- **More completion rules**: for example "answer N questions", "reach X% in category Y" or "finish the category path".

## Reporting

- **Per-question statistics**: facility and discrimination per question, to spot poor or too-easy questions.
- **Student progress over time**: a chart of score trend per category.
- **Data export**: CSV/Excel export of sessions, if Report Builder doesn't already cover it.

## Category path

- **Unlock conditions**: release stages on dates, or let the teacher release them by hand.
- **Branching paths**: send students to different stages based on their score, not just a linear sequence.

## Platform

- **Web services and Moodle Mobile app support**: add `db/services.php` and mobile app integration.
- **Notifications**: remind students who haven't practised in a set number of days.
- **Gamification**: streaks, or badges via Moodle badge criteria.

## Engineering

- **Behat coverage**: acceptance tests for the student session flow and the category path.
- **Accessibility audit**: check the session and summary pages against WCAG 2.1 AA.
