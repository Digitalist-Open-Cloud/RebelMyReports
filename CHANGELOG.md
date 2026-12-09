# Changelog

## Unreleased

### Changed

- Requires Matomo 6 and PHP 8.1.

## [5.0.3] - 2026-12-04

### Changed

- With more than five report pages in "My Reports", the menu shows them in a drop-down with a search, as Matomo does for goals. The page of a report in "My Reports" is now named by the number of the report, so a saved link to such a page has to be made again.
- The list of reports fits its box: long names of dimensions and metrics are cut and shown in full when pointed at, "Created" and "Updated" share a column, and a report for all websites is marked next to its name.

## [5.0.2] - 2026-11-30

### Added

- The command `rebelmyreports:import-customreports` creates a report for each report of the CustomReports plugin, with `--dry-run` to check the reports first and `--idsite` for one website. Deleted reports are left out, paused reports stay paused, and reports that shared a page share one again.

## [5.0.1] - 2026-11-25

### Fixed

- A dashboard widget of a report that was deleted says that the report is gone, instead of failing to load.

## [5.0.0] - 2026-11-23

### Added

- Reports built from any combination of Matomo's dimensions and metrics, archived like Matomo's own, so they work with segments, date ranges, exports, dashboards and scheduled reports.
- Three kinds of report: a table with nested dimensions, metrics over time, and a key figure with the change since the previous period.
- A table report can open as a table, a vertical bar graph, a pie chart or a tag cloud.
- Calculated metrics: a formula over other metrics, with a format.
- A segment filter, metric filters, sorting and a row limit for a report.
- Value groups, which count several values of a dimension as one row.
- "My Reports" in the reporting menu, with "Manage reports": an editor with a preview, and pausing, duplicating and ordering of reports. A report gets a page of its own or goes on an existing page of any category.
- Reports and calculated metrics can be copied to another website, and a super user can make a report for all websites.
- The list of reports shows for which days a report has data, how many days are waiting to be archived, and which periods could not be archived.
- The commands `rebelmyreports:list` and `rebelmyreports:archive`, to archive single reports or the reports of a website right away, or to build their data again for a date range.
- "Invalidate My Reports" under Administration > System, to have the data of reports built again for a period and a segment.
- "My Reports documentation" under Administration > System, with example reports to start from.
- Limits a super user sets for the number of dimensions, the rows kept and how long a query may run.
- English and Swedish.
