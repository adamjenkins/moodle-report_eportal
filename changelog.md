# Changelog

All notable changes to the learning e-portal results report (`report_eportal`) are documented in
this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this plugin
uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-12-24

First alpha release, for Moodle 5.3.

### Added

- A student's own page: the table can be sorted by activity, type, status, grade and last update; empty and hidden
  grades sort last. It opens in course order. Each attempt shows its date and its score apart, and "Last updated" shows
  the date an external tool's grade was given (never for a hidden grade).
- A MEXCBT test that a student has started but not handed in is shown as "In progress". It does not count as taken in
  the school view.
- Class view: students × MEXCBT and external tool (LTI) activities, with a
  curriculum guideline code (学習指導要領コード) filter and group support.
- Student view: a student's own results and attempt history (student-safe subset).
- Question analysis per MEXCBT delivery from `answered` study logs, with a privacy
  threshold (`itemanalysisminstudents`).
- School (category) view with aggregated figures only.
- Download of the class view through `\core\dataformat`, with the user identifier (UUID)
  when `ltisource_eportal` is installed.
- All sibling plugins are optional (soft dependencies).
- Class view: every result column and the UUID column can be sorted both ways; empty and hidden
  grades sort last.
- Question analysis: sortable by question, answers, correct answers and correct rate.
- School view: a sortable, paged table (50 courses per page); figures are computed only for
  the courses on the page when sorting by course name.
- A student viewing their own results is logged with a new "Own learning e-portal results
  viewed" event at the participating education level.
- School view: each course's figures are kept in a cache (new cache definition "School view
  figures per course"), so sorting by a figure is much faster in large categories. A course's
  figures are refreshed when its grades, enrolments, role assignments, activities or MEXCBT
  results change, and in any case after 10 minutes.

### Changed

- School view: the notice for a site without `mod_mexcbt` says only that the taken rate and
  average score need it.
- The status badge, the correct-rate bar, the question analysis page and the school view are
  drawn by templates (`report_eportal/badge`, `progress`, `item_view`, `category_view`), which a
  theme can override.
- CI clones the sibling plugins anonymously; the `EPORTAL_CI_TOKEN` secret is no longer used.

### Fixed

- Download: an activity name that starts like a spreadsheet formula (`=`, `+`, `-`, `@`) is
  neutralised in the header row as well as in the data rows.
- School view: averages leave out grade items and grades hidden in the gradebook unless the
  viewer has `moodle/grade:viewhidden` in that course.
- Question analysis refuses a course module id from another course or of another type
  (unchanged behaviour, now covered by tests).
- Class view and download: codes that contain a dot, a space or Japanese characters can be
  chosen in the code filter. A code the course does not use is ignored instead of hiding every
  column.

### Security

- Class view: a curriculum guideline code that contains HTML (from a MEXCBT test selection or a
  restored backup) is shown as plain text in the code filter menu. Before, it was inserted into
  the page as markup.
- Download: in the HTML and PDF formats, student names, class names and activity names are
  written as text, so characters such as `<` and `&` no longer turn into markup.
