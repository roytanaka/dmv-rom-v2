# Step script for the "Offer a Shift to Chosen groups" article (#1012, ADR-0021 §4, ADR-0025).
#
# Persona: the President — super-tier, so the "Choose who can sign up" card renders on Visitor
# Wayfinders' Settings tab and New shift renders on its Schedule. The demo seed turns the setting
# on for Visitor Wayfinders only, as in v1 (#1054), and seeds the MIS group list.
# Run: resources/help/screenshot-runner/run.sh offer-a-shift-to-chosen-groups

persona margaret.chen@dmv.test
start /groups/visitor-wayfinders/settings

act showChooseWhoCanSignUp 01       # the Sign-ups section: Choose who can sign up On
nav /groups/visitor-wayfinders/scheduling
act openWayfindingSchedule          # open this month's Wayfinding Schedule
act openNewShiftDialog              # the New shift dialog
act chooseChosenGroupsWithMis 02    # Audience set to Chosen groups, the MIS Groups ticked
