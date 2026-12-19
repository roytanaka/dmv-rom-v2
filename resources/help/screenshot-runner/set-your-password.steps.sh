# Step script for the "Set your password" article (#1177, ADR-0035 §7).
#
# Persona: Ruth Ibrahim, a First sign-in Persona with no password. Her Membership number is
# R5507AB, so the runner signs in with its last 4 characters instead of the dev password:
#   DEV_PASSWORD=07AB resources/help/screenshot-runner/run.sh set-your-password
# Reseed first if anyone has already saved a password for her: saving one ends the First sign-in.
# Shoot the page only; do not save a password in the run.

persona ruth.ibrahim@dmv.test
start /set-password

nav /set-password 01   # Set password: "Welcome, Ruth", New password, Confirm new password, Save password
nav /dashboard 02      # any other page comes back to Set password
