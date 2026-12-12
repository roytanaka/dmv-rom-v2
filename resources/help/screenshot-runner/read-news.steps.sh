# Step script for the "Read News" article (#524, #988, ADR-0025, ADR-0040).
#
# Persona: a Full-standing Docents member, an ordinary reader of News.
# Needs a fresh seed: the pinned All Members Post and the Docents Post.
# Run: resources/help/screenshot-runner/run.sh read-news

persona amara.abara@dmv.test
start /news

nav /news 01                    # News, pinned Post first, then the newest Post
nav /news?group=docents 02      # the filter row with the Docents chip selected
nav /news
act openFirstPostPage 03        # the Post page: author, Group, date, title, full message
nav /groups/docents
act showGroupNewsCard 04        # the Overview's News card: latest Posts and See all news
