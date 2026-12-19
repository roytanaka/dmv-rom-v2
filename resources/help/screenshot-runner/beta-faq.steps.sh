# Step script for the "Beta questions and answers" article (#1178, spec #1175, ADR-0035 §6).
#
# Persona: a Full-standing Docents member. The article is the one a guest can read too, but
# the runner always signs in, and the article walks no screen of the app.
# Run: resources/help/screenshot-runner/run.sh beta-faq
#
# The article answers questions; it has no task steps to shoot. The Beta banner that links
# here shows only with the Beta mail switch on (MAIL_DAILY_PASS_OFF=true), so a shot of it
# needs that set on the machine that runs this. The script keeps no steps until someone
# decides the article needs a picture of the banner.

persona amara.abara@dmv.test
start /dashboard
