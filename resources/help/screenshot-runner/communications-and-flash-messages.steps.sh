# Step script for the "Speak to the whole DMV from Communications" article (#1163, spec #1158,
# ADR-0043).
#
# Persona: the Chair of Docents, an org-wide sender (a Chair of an active Group), so the
# Communications row and page are live. Oliver is also a Member of Docents, so he reads all three
# seeded Flash Messages in the pop-up (two to All Members, one to Docents).
# Run: resources/help/screenshot-runner/run.sh communications-and-flash-messages
#
# Needs the `communications` flag on. The pop-up shows only messages the Persona has not hidden:
# reseed, or empty `flash_message_hidden`, before a shoot. The runner's login uses up the first
# visit, so startNewVisit signs in again without following the redirect; the next page then
# opens the pop-up. The script undoes its own Don't show again, so the demo data is left as it was.

persona oliver.bennett@dmv.test
start /officer/communications

nav /officer/communications 01   # Post or email: To, Send as, Subject, Message, the Post button
act showFlashMessagesSection 02  # Flash Messages: the intro, New Flash Message, the live list with Edit and End now
act openNewFlashMessageDialog 03 # the New Flash Message dialog: To, Message, Show until, Signed
nav /officer/communications      # reload to close the dialog
act startNewVisit                # sign out and in again, so the next page is the first of a visit
nav /dashboard
act waitForFlashPopup 04         # the Flash Messages pop-up: each message, Don't show again, Close
act hideFirstFlashMessage 05     # the first message hidden: "This message won't pop up again" and Undo
act undoFlashMessage             # undo, so the message pops up again next time
