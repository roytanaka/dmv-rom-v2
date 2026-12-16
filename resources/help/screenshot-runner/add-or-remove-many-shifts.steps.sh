# Step script for the "Add or remove many Shifts at once" article (#526, #1098, ADR-0025).
#
# Persona: the Scheduler of Docents — a schedule admin, so the Bulk shifts control
# renders on an open Schedule's agenda. The demo seed drafts next month on Docents,
# empty, the Schedule a Scheduler fills in bulk.
# Shot 03: the dialog with New kind is taller than 800 px, so its buttons clip. Hand-shoot
# it at 1280 x 900 (agent-browser set viewport 1280 900) after the runner's pass.
# Run: resources/help/screenshot-runner/run.sh add-or-remove-many-shifts

persona james.tremblay@dmv.test
start /groups/docents/scheduling

act openDraftSchedule 01            # the draft Schedule's agenda: the Bulk shifts control
act openBulkShiftsDialog 02         # the Bulk-create shifts dialog: weekdays with All days, times, dates, and the Create shifts, Delete matching and Change kind verbs
act revealNewKind 03                # Change kind pressed once: the New kind field below Kind, nothing run yet
