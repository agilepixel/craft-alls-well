# Release notes for All's Well

## 1.0.0 - 2026-12-02

The first release, for Craft CMS 5.

- Connects a Craft site to All's Well with one click from Utilities → All's Well, or with a site token or your team's enrolment key on the same screen, at the command line or in the environment.
- Reports every hour from cron: the versions of Craft, PHP and the database, every installed plugin, the Composer packages installed for production, the site's administrators and 16 checks, such as dev mode in production, critical updates waiting, open registration and failed queue jobs.
- Makes a report due, sent at the next cron run or visit, when a plugin is installed, enabled, disabled or removed, when project config is applied and when an administrator changes. Says goodbye when it is disabled or uninstalled.
- Without cron, sends a report that is due after a visit, where the server can hand the page over first.
- A copy of the database, at another address or in another environment, sends and saves nothing, unless `ALLS_WELL_KEY` enrols it as a site of its own.
- Alerts administrators in the control panel when the site was deleted in All's Well, when reports stop or are refused, and in production when it may be a copy.
- `php craft alls-well/report`, `connect`, `status` and `disconnect`.
