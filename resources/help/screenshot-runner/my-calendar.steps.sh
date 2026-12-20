# Step script for the "My Calendar" overview article (#1049, spec #898, ADR-0025).
#
# Persona: a Full-standing Docents member. She holds Sign-ups this month, and the
# DemoSeeder gives her one accepted Invitation about six weeks out (the Long-service
# awards luncheon, with an Option) and one in the past. Reseed before shooting, so
# the Invitation dates sit where the script expects them: the luncheon lands next
# month unless the run falls in the last days of a month.
# Shoot with the `meetings` flag on, so the Show list carries Meetings (#1196).
# Run: resources/help/screenshot-runner/run.sh my-calendar

persona amara.abara@dmv.test
start /calendar

nav /calendar 01                    # the Agenda: this month from today, the month stepper and the Show list
act showMyCalendarGrid 02           # the Calendar view: the month grid with entry counts on busy days
act openMyCalendarDay 03            # a day's sheet listing its entries as cards
nav /calendar
act showMyCalendarAgenda            # back to the Agenda; the page remembers the view
act openMyCalendarFilter 04         # the Show list open: All, Invitations, Meetings, then each Group
nav /calendar?filter=invitations
act stepMyCalendarForward 05        # next month, Invitations only: the luncheon with its Host and Option, and Show all
