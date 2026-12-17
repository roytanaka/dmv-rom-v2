# Step script for the "The org-wide reports" article (#526, #1150, ADR-0025).
#
# Persona: the President — super-tier, so the Reports row shows under Officer Tools and every
# DMV-wide hours report renders, with the report links across the top.
# Run: resources/help/screenshot-runner/run.sh the-org-wide-reports

persona margaret.chen@dmv.test
start /dashboard

nav /officer/reports 01             # the Reports row opens Summary Committee Statistics: report links across the top
nav /officer/reports/ranked 02      # Active Members Ranked Hours: Members by total hours, most first
