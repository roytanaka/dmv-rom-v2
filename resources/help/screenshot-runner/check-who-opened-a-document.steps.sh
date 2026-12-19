# Step script for the "Check who opened a Document" article (#754, ADR-0030).
#
# Persona: the President — super-tier, so the Site status row and its Download log tab render.
# Run: resources/help/screenshot-runner/run.sh check-who-opened-a-document
#
# The demo seed writes no download rows. Open a few Documents first, as several
# Personas in more than one Group, so the log has rows to show. Shot 02 filters on
# the Docents Group by its seeded id (19); check it after a seeder change.
#
# Needs a reshoot (#1170): the Download log moved into Site status
# (/officer/site-status/downloads), so 01.png and 02.png are the old Download log page
# shots (title, breadcrumb, rail row and missing tab strip predate the move).

persona margaret.chen@dmv.test
start /dashboard

nav /officer/site-status/downloads 01            # the Download log tab: filters above, newest rows first
nav /officer/site-status/downloads?group=19 02   # filtered to the Docents Group
