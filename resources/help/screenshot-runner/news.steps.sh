# Step script for the "What News is for" overview article (#524, #988, ADR-0025, ADR-0040).
#
# Persona: a Full-standing Docents member, an ordinary reader of News.
# Needs a fresh seed: the pinned All Members Post tops the feed.
# Run: resources/help/screenshot-runner/run.sh news

persona amara.abara@dmv.test
start /news

nav /news 01                # News: pinned Post on top, filter row, Post cards with author, Group, date
