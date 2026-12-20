# Step script for the "Meetings you take part in" article (#1201, ADR-0025, ADR-0044).
#
# Persona: a Full-standing Docents member. She is not in the Executive committee, so its
# Meetings tab shows her each published meeting's title, date and place, without the
# description, video link or files. The My Calendar Show list carries the Meetings option.
# Shoot with the `meetings` flag on: `php artisan flags:switch meetings on --everyone`.
# Run: resources/help/screenshot-runner/run.sh meetings-you-take-part-in

persona amara.abara@dmv.test
start /groups/executive/meetings

nav /groups/executive/meetings 01   # another Group's Meetings tab: Upcoming and Past cards, no files
nav /calendar
act openMyCalendarFilter 02         # the My Calendar Show list open: All, Invitations, Meetings, then each Group
