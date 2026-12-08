# Changes

## 0.1.0 (unreleased, alpha)

- Class view: students × MEXCBT and external tool (LTI) activities, with a
  curriculum guideline code (学習指導要領コード) filter and group support.
- Student view: a student's own results and attempt history (student-safe subset).
- Question analysis per MEXCBT delivery from `answered` study logs, with a privacy
  threshold (`itemanalysisminstudents`).
- School (category) view with aggregated figures only.
- Download of the class view through `\core\dataformat`, with the user identifier (UUID)
  when `ltisource_eportal` is installed.
- All sibling plugins are optional (soft dependencies).
- Download: an activity name that starts like a spreadsheet formula (`=`, `+`, `-`, `@`) is
  neutralised in the header row as well as in the data rows.
- School view: averages leave out grade items and grades hidden in the gradebook unless the
  viewer has `moodle/grade:viewhidden` in that course.
- Class view: every result column and the UUID column can be sorted both ways; empty and hidden
  grades sort last.
- Question analysis: sortable by question, answers, correct answers and correct rate.
- School view: now a sortable, paged table (50 courses per page); figures are computed only for
  the courses on the page when sorting by course name.
- School view: the notice for a site without `mod_mexcbt` now says only that the taken rate and
  average score need it.
- A student viewing their own results is logged with a new "Own learning e-portal results
  viewed" event at the participating education level.
- Question analysis refuses a course module id from another course or of another type
  (unchanged behaviour, now covered by tests).
