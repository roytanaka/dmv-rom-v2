# Step script for the "Set Reminders and the empty-desk alert for your Group" article
# (#526, ADR-0025). Shot on the Group Settings tab (#608, ADR-0027 §2).
#
# Persona: the Scheduler of Docents — a schedule admin, so both settings cards render
# on the Group Settings tab. They show only to a Scheduler or Chair.
# Run: resources/help/screenshot-runner/run.sh set-reminders-and-the-empty-desk-alert

persona james.tremblay@dmv.test
start /groups/docents/settings

act showShiftReminders 01           # Emails to members: Shift reminders On, with the days before a shift
act showEmptyDeskAlert 02           # the Empty-desk alert On: days ahead, and the kinds to watch
