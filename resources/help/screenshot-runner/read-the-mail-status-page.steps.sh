# Step script for the "Read the Mail status page" article (#527, ADR-0024 §10).
#
# Persona: the President — super-tier, so the Site status row and its Mail tab render.
# Run: resources/help/screenshot-runner/run.sh read-the-mail-status-page
#
# Drain the queue just before, so the page shows a fresh scheduler time and a recent send
# with no warning. See README.md, "Shots that send mail".
#
# Needs a reshoot (#1168): Mail status moved into Site status (/officer/site-status), so
# 01.png is the old Mail status page shot (title, breadcrumb and rail row predate the move).

persona margaret.chen@dmv.test
start /dashboard

nav /officer/site-status 01   # the Site status page on the Mail tab: the four values, no warnings
