# Step script for the "Write a Post" article (#524, #988, ADR-0025, ADR-0040).
#
# Persona: the Secretary of Communications, an Officer who may post to her Group,
# so the "New post" control, the composer, and her own Post's menu render.
# Needs a fresh seed: her seeded Communications Post is the first card with a menu.
# Nothing is published, so the script leaves the demo data as it found it.
# Run: resources/help/screenshot-runner/run.sh post-a-news-item

persona nadia.haddad@dmv.test
start /news

nav /news 01                # News with the "New post" button
act openNewsComposer 02     # the New post panel open: Audience (the one Group, preselected), Title, Body, Also email it, Pin it
nav /news                   # reload to close the panel
act fillNewsComposer 03     # the panel filled in: Communications, a title and a body
nav /news                   # reload to close the panel
act openOwnPostMenu 04      # the three-dot menu on her Post: Edit, Pin, Delete
