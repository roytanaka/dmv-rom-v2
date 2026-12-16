# Step script for the "Browse your Group's objects and Favourites" article (#1064, ADR-0039 §3, §8).
#
# Persona: Oliver Bennett — a plain Member of Gallery Interpreters (he chairs Docents, but holds
# no role in GI), so the tab shows no officer buttons. The demo seeds GI's Objects with folders,
# a comment, one Unavailable Object and six Favourites, one of them his (DemoSeeder::favourites()).
# Object ids are not stable across seeds, so the shots select by search or by the Favourites link.
# Run: resources/help/screenshot-runner/run.sh objects-and-favourites

persona oliver.bennett@dmv.test
start /groups/gallery-interpreters/objects

act showObjectsSwitch 01            # the switch, search box and the list A to Z, Select an object
act searchMeteorite                 # narrow the list to Meteorite fragment (no shot)
act openFirstObject 02              # Meteorite fragment selected: Unavailable badge, comment, folder, figures
nav /groups/gallery-interpreters/objects?view=favourites
act showObjectsSwitch 03            # the Favourites table: Like on others' rows, Change and Remove on his
act openAddFavouriteDialog 04       # the Add your favourite dialog: Object, Why I like it, Save
