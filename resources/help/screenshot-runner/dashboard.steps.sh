# Step script for the "Dashboard" overview article (#524, #1029, ADR-0025).
#
# Persona: a Full-standing Docents member. Her Dashboard fills all four panels
# (PRD #814): upcoming Shifts, an Invitation waiting for her reply, recent
# News, and her Group tiles. The DemoSeeder seeds no Invitations, so before
# shooting, create an Open future Invitation with her as a No-reply Guest
# (tinker), and delete it after. The #1029 shot used one hosted by Margaret Chen.
# Run: resources/help/screenshot-runner/run.sh dashboard

persona amara.abara@dmv.test
start /dashboard

nav /dashboard 01           # the Dashboard: My next Shifts, Invitations, Recent News, My Groups
