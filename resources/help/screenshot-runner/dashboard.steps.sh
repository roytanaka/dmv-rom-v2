# Step script for the "Dashboard" overview article (#524, #1029, #1042, ADR-0025).
#
# Persona: a Full-standing Docents member. Her Dashboard fills all four panels
# (PRD #814): upcoming Shifts, Invitations waiting for her reply, recent News,
# and her Group tiles. The DemoSeeder seeds her two Open Invitations with no
# reply (#1043), so reseed before shooting if the Invitations panel is empty.
# The four framed cards (#1041) run to about 1150 px, so shoot at 1280 x 1180
# to keep My Groups in frame.
# Run: VIEWPORT_HEIGHT=1180 resources/help/screenshot-runner/run.sh dashboard

persona amara.abara@dmv.test
start /dashboard

nav /dashboard 01           # the Dashboard: My next Shifts, Invitations, Recent News, My Groups
