# Step script for the "Post a news item" article (#524, ADR-0025).
#
# Persona: the Secretary of Communications — an Officer who may post to her Group,
# so the "New post" control and the composer render.
# Run: resources/help/screenshot-runner/run.sh post-a-news-item

persona nadia.haddad@dmv.test
start /news

nav /news 01                # the feed with the "New post" button
act openNewsComposer 02     # the New post panel open: Audience, Title, Body
