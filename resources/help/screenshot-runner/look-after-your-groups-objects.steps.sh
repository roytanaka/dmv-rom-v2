# Step script for the "Look after your Group's objects" article (#1064, ADR-0039 §3, §11).
#
# Persona: Margaret Chen — President, super-tier, and a member of Gallery Interpreters, so she
# manages its Objects. No dedicated GI Scheduler Persona exists in the catalogue. The demo
# seeds one Archived Object, Plaster footprint cast (DemoSeeder::GALLERY_INTERPRETER_ARCHIVED).
# The runner never confirms a dialog, so the demo data stays as seeded.
# Run: resources/help/screenshot-runner/run.sh look-after-your-groups-objects

persona margaret.chen@dmv.test
start /groups/gallery-interpreters/objects

act openAddObjectDialog 01          # the Add an object dialog: Name, Folder, Add, Cancel
nav /groups/gallery-interpreters/objects
act searchAmethyst                  # narrow the list to Amethyst geode (no shot)
act openFirstObject 02              # its detail: Rename, Edit comment, Mark Unavailable, Archive, Change folder
act openMarkUnavailableConfirm 03   # the confirm, with the count of upcoming sign-ups that keep it
nav /groups/gallery-interpreters/objects
act showArchivedUnderShortList      # a short list, so the Archived (1) line shows under it (no shot)
act openArchivedObject 04           # Plaster footprint cast selected under Archived (1), with Restore
