# Step script for the "Read your hours for the fiscal year" article (#524, ADR-0025).
#
# Persona: a Full-standing Docents member — she has hours across Groups, so the
# per-Group cards and the Year to date row render.
# Run: resources/help/screenshot-runner/run.sh read-your-hours

persona amara.abara@dmv.test
start /hours

nav /hours 01               # the fiscal-year picker and a Group card, month by month

# The Donations section (#1213) is not shot here: one script has one Persona, and the article's
# published 01 is Amara's. To show it, shoot as the Donor Persona (harriet.osei@dmv.test, two seeded
# Donations to Friends of Textiles & Costume, PeopleRecords on) with `act showOwnDonations 02`, and
# hand-place that shot.
