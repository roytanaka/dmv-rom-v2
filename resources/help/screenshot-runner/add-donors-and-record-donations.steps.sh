# Step script for the "Add donors and record Donations" article (#1216; #1210, #1211, #1212,
# ADR-0038 §16).
#
# Persona: Leah Friedman, Secretary of Friends of Textiles & Costume, a Group that takes donors, so
# Add donor, the Last donation column and the Donor rows' menu all render. Harriet Osei (the Donor
# Persona) sits on this roster with two seeded Donations. The screens sit behind the PeopleRecords
# flag: turn it on before you shoot. The script saves nothing, so it can run again without a reseed.
# Remove donor's confirmation is a browser confirm, which the runner cannot shoot.
# Run: resources/help/screenshot-runner/run.sh add-donors-and-record-donations

persona leah.friedman@dmv.test
start /groups/friends-of-textiles-costume/roster

nav /groups/friends-of-textiles-costume/roster 01     # the Members tab: Add donor, and the Last donation column
act searchDonorMatches 02                             # Add donor with "Harriet Osei" typed: Already on file, flagged Already on the roster
nav /groups/friends-of-textiles-costume/roster        # reload to close the dialog
act openDonorRowMenu 03                               # Harriet's row menu: Manage, Edit donor, Donations, Remove donor
nav /groups/friends-of-textiles-costume/roster        # reload to close the menu
act openDonorDonations 04                             # Harriet's Donations: two gifts, newest first, and the Date and Amount form
nav /groups/friends-of-textiles-costume/roster        # reload to close the dialog
act sortByLastDonation 05                             # the roster sorted by Last donation, newest first
