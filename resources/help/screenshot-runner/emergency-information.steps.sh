# Step script for the "Look up a Member's emergency contact" article (#1216, #1208, ADR-0038 §4).
#
# Persona: the Security desk (Desmond Clarke, PersonaCatalogue::SECURITY_EMAIL), Category Security
# with no Group. The page sits behind the PeopleRecords flag: turn it on before you shoot.
# Run: resources/help/screenshot-runner/run.sh emergency-information

persona desmond.clarke@dmv.test
start /officer/members/emergency

nav /officer/members/emergency 01     # the page: title, Print, Search by last name, and the rows
act searchEmergencyLastName 02        # the list narrowed to the last names that start with "Ch"
