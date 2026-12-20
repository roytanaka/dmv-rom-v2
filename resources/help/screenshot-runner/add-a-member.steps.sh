# Step script for the "Add a Member" article (#1216, #1215, ADR-0038 §5).
#
# Persona: the Records Chair (Leila Dubois, PersonaCatalogue::RECORDS_CHAIR_EMAIL), a member of the
# Records Group, which stewards member administration, so Add member shows on the Current list. Add
# member sits behind the PeopleRecords flag: turn it on before you shoot. The script types the
# Donor Persona's names so Already in the records lists her; it never saves, so it can run again.
# Run: resources/help/screenshot-runner/run.sh add-a-member

persona leila.dubois42@dmv.test
start /officer/members

nav /officer/members 01             # the Current list with Add member in the header
act searchAddMemberMatches 02       # the Add member dialog: Harriet Osei typed, Active picked, her record under Already in the records
