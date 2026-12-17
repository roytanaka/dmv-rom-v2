# Step script for the "Read Wayfinders activity" article (#1152, ADR-0025).
#
# Persona: the Records steward — Records reaches the org reports, and this is the report Records
# ran in Legacy as the Project Activity Report.
# Run: resources/help/screenshot-runner/run.sh read-wayfinders-activity

persona priya.nair@dmv.test
start /dashboard

nav /officer/reports/wayfinders-activity 01   # last month's list: Members beside Visitor Wayfinders Schedules, month picker above
