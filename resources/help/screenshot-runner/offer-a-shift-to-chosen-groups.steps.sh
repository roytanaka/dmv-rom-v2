# Step script for the "Offer a Shift to Chosen groups" article (#1012, ADR-0021 §4, ADR-0025).
#
# Persona: the Scheduler of Docents — a schedule admin, so the "Choose who can sign up" card
# renders on the Settings tab and New shift renders on a Schedule. The demo seed turns the
# setting on for Docents and seeds the MIS group list.
# Run: resources/help/screenshot-runner/run.sh offer-a-shift-to-chosen-groups

persona james.tremblay@dmv.test
start /groups/docents/settings

act showChooseWhoCanSignUp 01       # the Choose who can sign up card, its box ticked
nav /groups/docents/scheduling
act openDraftSchedule               # open next month's draft Schedule
act openNewShiftDialog              # the New shift dialog
act chooseChosenGroupsWithMis 02    # Audience set to Chosen groups, the MIS Groups ticked
