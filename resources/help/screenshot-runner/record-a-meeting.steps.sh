# Step script for the "Record a meeting" article (#526, #1201, ADR-0025, ADR-0044).
#
# Persona: the Secretary of the Executive committee. She records meetings, so New meeting
# and each card's Publish or Move to draft, Edit, Copy and Delete render on the Meetings
# tab. The demo seed puts one upcoming and one past meeting on Executive, each with the
# Executive as its Participant.
# Shoot with the `meetings` flag on: `php artisan flags:switch meetings on --everyone`.
# Run: VIEWPORT_HEIGHT=1180 resources/help/screenshot-runner/run.sh record-a-meeting
#
# The meeting dialog is taller than the 800 px viewport, so the run is 1280 x 1180.
# Step 05 moves the upcoming meeting to draft and the last step publishes it again, so
# the run leaves the demo data as it found it.

persona elena.rossi@dmv.test
start /groups/executive/meetings

nav /groups/executive/meetings 01   # the Meetings tab: New meeting, the Upcoming card with Move to draft, Edit, Copy
act openNewMeetingDialog 02         # the New meeting dialog: Title, Date and time, Participants (Executive chip), Agenda
nav /groups/executive/meetings
act searchMeetingParticipants 03    # "Docents" typed in the Participant search: Docents, Docents · Executive, people
nav /groups/executive/meetings
act openEditMeetingFiles 04         # the Edit meeting dialog scrolled to Files: the list, then Add a file
nav /groups/executive/meetings
act moveMeetingToDraft 05           # the upcoming meeting as a draft: the Draft badge, Publish and Delete
act openCopyMeetingDialog 06        # the Copy meeting dialog: title, location, video link and Participants, no date
nav /groups/executive/meetings
act publishMeeting                  # publish the draft again, so the demo data is as it was
