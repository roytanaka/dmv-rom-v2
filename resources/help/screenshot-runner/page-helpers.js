// In-page helpers for the help screenshot runner (PRD #516, ADR-0025, #521).
//
// These functions run inside the browser page, not in Node. The runner
// (`run.sh`) injects this file into the page with agent-browser's eval, then
// calls one function by name from a step script's `act` line.
//
// Why a helper library at all: agent-browser clicks do not open Radix (reka-ui)
// overlays — a menu or dialog stays shut. Anything that needs an open overlay is
// triggered here through the component's own keyboard contract instead. A step
// that only navigates does not come through here; it is a plain `nav` line.
//
// Everything hangs off `window.__help` so the runner has one stable entry point.
// Each function returns a boolean the runner can read back: true when it did its
// job, false when the target was not on the page (a script that drifted from the
// chrome). Keep them small and self-contained — this file is injected whole.

(function () {
    // The XSRF-TOKEN cookie Laravel sets, echoed back in the header VerifyCsrfToken reads.
    function csrfHeaders() {
        const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
        return {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': match ? decodeURIComponent(match[1]) : '',
        };
    }

    // Log in as a seeded Persona with a fetch, the way the runner asks for. The browser
    // daemon keeps its cookies between articles, and the login form is guest-only, so a
    // Persona left signed in by the previous article is signed out first — otherwise
    // every article after the first would silently shoot as that Persona. Prime the
    // session so Laravel sets the XSRF-TOKEN cookie (logout regenerates it), then POST
    // the credentials. The 302 to the dashboard is followed, so an ok response means we
    // hold a session cookie. The daemon keeps localStorage too, so a view choice a
    // previous run left behind (the Schedule's Agenda/Calendar toggle) is cleared, and
    // every run shoots the default chrome.
    async function login(email, password) {
        localStorage.clear();
        await fetch('/login', { credentials: 'same-origin' });
        await fetch('/logout', { method: 'POST', credentials: 'same-origin', headers: csrfHeaders() });
        await fetch('/login', { credentials: 'same-origin' });
        const response = await fetch('/login', {
            method: 'POST',
            credentials: 'same-origin',
            headers: csrfHeaders(),
            body: JSON.stringify({ email, password }),
        });
        return response.ok || response.redirected;
    }

    // Open a Radix menu. agent-browser cannot click one open, so we drive its keyboard
    // contract: focus the trigger and press Enter, which reka-ui opens the menu on.
    function pressEnterOn(trigger) {
        if (!trigger) return false;
        trigger.focus();
        trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        return true;
    }

    // Open the top-bar Help menu (the "?"). Its trigger carries the Help label as its
    // accessible name (English chrome, the language the shots are taken in).
    function openHelpMenu() {
        return pressEnterOn(document.querySelector('header [aria-haspopup="menu"][aria-label="Help"]'));
    }

    // Open the desktop locale switcher (the globe menu, shown at lg+). The trigger is the
    // only top-bar menu whose label is the current locale (EN or FR).
    function openLanguageSwitcher() {
        const triggers = Array.from(document.querySelectorAll('[aria-haspopup="menu"]'));
        return pressEnterOn(triggers.find((element) => /^(EN|FR)\b/.test(element.textContent.trim().toUpperCase())));
    }

    // Open the "New post" side sheet on the News page. The trigger is the header button whose
    // label is the new-post text (English chrome, the language the shots are taken in). The
    // sheet slides in from the right; waitFor finds its title field, then pauses for the slide.
    function openNewsComposer() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /new post/i.test(element.textContent.trim()));
        if (!button) return false;
        button.click();
        return waitFor(() => document.getElementById('post-title'));
    }

    // Open the New post sheet, pick the first Group Audience so "Also email it" and "Pin it"
    // both show, and write a sample title and body. The NativeSelect is a plain <select>, so
    // a `change` event drives it; the body goes through fillRichBody.
    async function fillNewsComposer() {
        if (!(await openNewsComposer())) return false;
        const select = document.getElementById('post-audience');
        const option = select && Array.from(select.options).find((element) => element.value.startsWith('group:'));
        if (!option) return false;
        setControl(select, option.value, 'change');
        typeInto(document.getElementById('post-title'), 'Volunteer lounge closed Monday');
        if (!fillRichBody('<p>The volunteer lounge is closed on Monday for painting. Please use the staff room on the second floor.</p>'))
            return false;
        return settle(400);
    }

    // Open the three-dot menu on the first Post the viewer may edit (their own Post).
    function openOwnPostMenu() {
        const trigger = Array.from(document.querySelectorAll('article button[aria-haspopup="menu"]'))[0];
        if (!trigger) return false;
        trigger.closest('article').scrollIntoView({ block: 'center' });
        return openMenuFrom(trigger);
    }

    // Follow the first Post title on News to its Post page. Post ids are not stable across
    // seeds, so a script cannot `nav` to one.
    function openFirstPostPage() {
        const link = Array.from(document.querySelectorAll('article h2 a[href*="/news/"]'))[0];
        if (!link) return false;
        return followLink(link);
    }

    // The News card on a Group's Overview tab.
    function showGroupNewsCard() {
        const link = Array.from(document.querySelectorAll('a')).find((element) => /^see all news$/i.test(element.textContent.trim()));
        const card = link?.closest('[data-slot="card"]');
        if (!card) return false;
        scrollUnderStickyStrip(card, 16);
        return settle();
    }

    // The Group page's tab strip sticks under the top bar once the page scrolls, so an element
    // scrolled to `block: 'start'` lands under both. Back off by their height together (the
    // 64 px top bar plus the 68 px tab strip, measured at 1280 px), plus `lead` for any heading
    // the shot should keep above the element.
    const STICKY_HEADER_HEIGHT = 132;
    function scrollUnderStickyStrip(element, lead = 0) {
        element.scrollIntoView({ block: 'start' });
        window.scrollBy(0, -(STICKY_HEADER_HEIGHT + lead));
    }

    // Resolve true after a pause, so a scroll or an opening overlay settles before the shot.
    function settle(ms = 300) {
        return new Promise((resolve) => setTimeout(() => resolve(true), ms));
    }

    // The My sign-ups panel tops the Scheduling tab and holds ShiftCards of its own, so a
    // walkthrough that points at the page's own controls skips anything inside it.
    function outsideMySignUps(element) {
        return !element.closest('section[aria-label="My sign-ups"]');
    }

    // Resolve once `test` returns something truthy (or give up after five seconds), then settle
    // so the change paints. For a step that waits on the page: a new URL, the Email menu's
    // Audiences, the composer's recipients, or the Sent step after a send.
    function waitFor(test) {
        return new Promise((resolve) => {
            const started = Date.now();
            const poll = setInterval(() => {
                const found = test();
                if (found || Date.now() - started > 5000) {
                    clearInterval(poll);
                    setTimeout(() => resolve(Boolean(found)), 500);
                }
            }, 50);
        });
    }

    // Click an Inertia link and resolve once the URL has changed, so the runner shoots the
    // page the link opens, not the page it left.
    function followLink(link) {
        const from = location.pathname;
        link.click();
        return waitFor(() => location.pathname !== from);
    }

    // The Scheduling tab's schedule links. A seeded Schedule's id is not stable across
    // seeds, so a script cannot `nav` to its permalink; it picks a link instead. Each
    // list item is a TextLink to `/groups/<slug>/scheduling/<id>`, so a permalink is an
    // anchor whose href carries a segment after `/scheduling/`.
    function scheduleLinks() {
        return Array.from(document.querySelectorAll('a[href*="/scheduling/"]')).filter((element) =>
            /\/scheduling\/[^/]+$/.test(new URL(element.href).pathname),
        );
    }

    // Open the first Schedule's agenda from the Scheduling tab's list.
    function openFirstSchedule() {
        const link = scheduleLinks()[0];
        if (!link) return false;
        return followLink(link);
    }

    // Follow a schedule link, then scroll the opened Schedule's head into view, past the My
    // sign-ups panel that tops the page.
    async function openSchedule(link) {
        if (!link) return false;
        const moved = await followLink(link);
        if (!moved) return false;
        const back = Array.from(document.querySelectorAll('a')).find((element) => /all schedules/i.test(element.textContent.trim()));
        if (back) scrollUnderStickyStrip(back);
        return true;
    }

    // Open the current month's Schedule — the one whose name carries this month and year, as
    // the demo seed names it. Falls back to the first Schedule when no name matches. The month
    // Schedule is the one with seats still free and the Persona's own upcoming seat, so the
    // Sign up and Drop walkthroughs shoot here.
    function openCurrentMonthSchedule() {
        const now = new Date();
        const name = `${now.toLocaleString('en-CA', { month: 'long' })} ${now.getFullYear()}`;
        const links = scheduleLinks();
        return openSchedule(links.find((element) => element.textContent.trim() === name) ?? links[0]);
    }

    // Open the draft Schedule — the one whose list card carries the Draft badge. The demo seed
    // drafts a month ahead on Docents, empty, the state a Scheduler is in right after creating it.
    // Only a schedule admin sees a draft, so this helper is for the officer walkthroughs.
    function openDraftSchedule() {
        const isDraft = (link) =>
            Array.from(link.closest('[data-slot="card"]')?.querySelectorAll('*') ?? []).some(
                (element) => element.children.length === 0 && element.textContent.trim() === 'Draft',
            );
        return openSchedule(scheduleLinks().find(isDraft));
    }

    // Open Visitor Wayfinders' month Schedule for this month, named "Wayfinding - December 2026"
    // as the demo seed names it. The Chosen groups walkthrough shoots its New shift dialog here.
    function openWayfindingSchedule() {
        const now = new Date();
        const name = `Wayfinding - ${now.toLocaleString('en-CA', { month: 'long' })} ${now.getFullYear()}`;
        return openSchedule(scheduleLinks().find((element) => element.textContent.trim() === name));
    }

    // Open last month's Schedule — named for last month and year, as the demo seed names it.
    // Every tour on it was worked and signed out, so its seats carry filed visitor counts and
    // the correction walkthrough shoots here.
    function openLastMonthSchedule() {
        const now = new Date();
        const last = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        const name = `${last.toLocaleString('en-CA', { month: 'long' })} ${last.getFullYear()}`;
        return openSchedule(scheduleLinks().find((element) => element.textContent.trim() === name));
    }

    // Scroll the Scheduling tab's list of schedules into view, below the My sign-ups panel.
    // The first schedule card lands under the sticky tab strip with its heading above it.
    function showScheduleList() {
        const link = scheduleLinks()[0];
        if (!link) return false;
        scrollUnderStickyStrip(link.closest('[data-slot="card"]') ?? link, 40);
        return true;
    }

    // From the Directory, open the profile of the first Member in the roster who is
    // not the signed-in Persona. Seeded ids are not stable across reseeds, so a
    // script cannot `nav` to a peer's permalink; the roster's own name links are.
    // The signed-in Member's id comes from the Inertia page props, read through the
    // mounted Vue app's `$page` (Inertia clears the `data-page` attribute once it
    // boots). The click is followed, so the runner shoots the profile, not the roster.
    function openAnotherMembersProfile() {
        const page = document.getElementById('app')?.__vue_app__?.config.globalProperties.$page;
        const self = String(page?.props?.auth?.user?.id ?? '');
        const link = Array.from(document.querySelectorAll('a[href*="/members/"]')).find(
            (element) => new URL(element.href).pathname.split('/').pop() !== self,
        );
        if (!link) return false;
        return followLink(link);
    }

    // On a Member's profile, scroll the Member administration card — the No email checkbox —
    // into view for the shot. The card renders only for a viewer with member-administration
    // authority (a Records steward), whose payload carries the `no_email` field.
    function showNoEmailControl() {
        const checkbox = document.getElementById('no-email');
        if (!checkbox) return false;
        (checkbox.closest('[data-slot="card"]') ?? checkbox).scrollIntoView({ block: 'center' });
        return settle();
    }

    // The first button whose label matches, English chrome. `within` narrows the search to
    // elements passing a predicate (say, outside a panel).
    function buttonLabelled(pattern, within = () => true) {
        return Array.from(document.querySelectorAll('button')).find((element) => pattern.test(element.textContent.trim()) && within(element));
    }

    // Expand the rail's Browse Groups section. It is a reka-ui Collapsible, which toggles on
    // a plain click (unlike a menu, which needs the keyboard contract), but the step
    // vocabulary is nav/act only, so the click comes through a helper.
    function openBrowseGroups() {
        const trigger = buttonLabelled(/browse groups/i);
        if (!trigger) return false;
        if (trigger.getAttribute('aria-expanded') !== 'true') trigger.click();
        return true;
    }

    // Scroll the first Agenda Shift card carrying the given button label under the sticky
    // strip, so the shot shows that card and its control rather than the page head. The
    // My sign-ups panel above the Agenda holds ShiftCards too, so its buttons are skipped:
    // the walkthrough points at the Agenda. Resolves after the scroll settles.
    function showShiftWithButton(pattern) {
        const button = pageButtonLabelled(pattern);
        if (!button) return false;
        scrollUnderStickyStrip(button.closest('[data-slot="card"]') ?? button);
        return settle();
    }

    // Click a button, then give an overlay or inline form time to open before the shot. Dialogs
    // here are controlled by a plain click handler, so a DOM click opens them; only a Radix
    // menu needs the keyboard contract (see pressEnterOn).
    function clickAndSettle(button) {
        if (!button) return false;
        button.click();
        return settle(500);
    }

    // Click, then wait for what the click opens rather than a fixed pause: a fetch or a send
    // decides how long it takes.
    function clickAndWaitFor(element, test) {
        if (!element) return false;
        element.click();
        return waitFor(test);
    }

    // Open a Radix menu and give it time to paint.
    function openMenuFrom(trigger) {
        if (!pressEnterOn(trigger)) return false;
        return settle(400);
    }

    // The items of the open Radix menu.
    function menuItems() {
        return Array.from(document.querySelectorAll('[role="menuitem"]'));
    }

    // The first button with this label outside the My sign-ups panel, so a walkthrough points at
    // the page's own controls, not the panel's copies.
    function pageButtonLabelled(pattern) {
        return buttonLabelled(pattern, outsideMySignUps);
    }

    // The Scheduling tab's list view, as a schedule admin: the New schedule button, then the
    // list of schedules below it.
    function showNewScheduleButton() {
        const button = pageButtonLabelled(/^new schedule$/i);
        if (!button) return false;
        scrollUnderStickyStrip(button, 24);
        return settle();
    }

    function openNewScheduleDialog() {
        return clickAndSettle(pageButtonLabelled(/^new schedule$/i));
    }

    // An opened Schedule's authoring controls.
    function openNewShiftDialog() {
        return clickAndSettle(pageButtonLabelled(/^new shift$/i));
    }

    function openBulkShiftsDialog() {
        return clickAndSettle(pageButtonLabelled(/^bulk shifts$/i));
    }

    // The Bulk shifts dialog's outline Change kind button (#1097) switches the dialog into its
    // Change kind mode: New kind shows, and one Change kind button runs. Nothing runs here.
    function revealNewKind() {
        return clickAndSettle(dialogButtonLabelled(/^change kind$/i));
    }

    // A card on the Group Settings tab still outside the one form (Tours, Tour rules), found by its
    // title.
    function cardTitled(pattern) {
        return Array.from(document.querySelectorAll('[data-slot="card"]')).find((element) => pattern.test(element.textContent.trim())) ?? null;
    }

    function showCardTitled(pattern) {
        const card = cardTitled(pattern);
        if (!card) return false;
        scrollUnderStickyStrip(card, 16);
        return settle();
    }

    // A section of the Group Settings form (#1071), found by its id: emails-to-members, sign-ups,
    // shift-kinds, group-tours or sub-groups.
    function showSettingsSection(id) {
        const section = document.getElementById(id);
        if (!section) return false;
        scrollUnderStickyStrip(section, 16);
        return settle();
    }

    // Emails to members, topped by Shift reminders (#486).
    function showShiftReminders() {
        return showSettingsSection('emails-to-members');
    }

    // The Empty-desk alert setting (#487), framed from its own title under Shift reminders. The demo
    // seeds it off, so switch it on (never saved) to show its details.
    async function showEmptyDeskAlert() {
        const title = document.getElementById('empty-desk-enabled-title');
        const toggle = document.getElementById('empty-desk-enabled');
        if (!title || !toggle) return false;
        if (toggle.getAttribute('aria-checked') !== 'true') toggle.click();
        await settle();
        scrollUnderStickyStrip(title, 16);
        return settle();
    }

    function showShiftKinds() {
        return showSettingsSection('shift-kinds');
    }

    // The Tours card on the Group Settings tab (#788, ADR-0033 §1): the Tour list and kind mapping.
    function showTours() {
        return showCardTitled(/^tours/i);
    }

    // The Tour rules card (#793): the trainee Tour, the starter Tours and the LOA rule.
    function showTourRules() {
        return showCardTitled(/^tour rules/i);
    }

    // The Group tours card on the Group Settings tab (#794, ADR-0032 §6): the group-tour settings
    // and the booking types.
    function showGroupTours() {
        return showSettingsSection('group-tours');
    }

    // The Group tours card's Add dialog: a booking type's name and both rates.
    function openAddBookingType() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /^add booking type$/i.test(element.textContent.trim()));
        return clickAndWaitFor(button, () => openDialog());
    }

    // The Scheduling tab's "Add group tour" button (#795): the Booking form.
    function openAddGroupTour() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /^add group tour$/i.test(element.textContent.trim()));
        return clickAndWaitFor(button, () => openDialog());
    }

    // The month's group-tour Schedule (#795): follow the first "Group tours – <month>" link on the
    // Scheduling list. A Schedule's id is not stable across seeds, so the script cannot `nav` to it.
    function openGroupTourSchedule() {
        const link = Array.from(document.querySelectorAll('a[href*="/scheduling/"]')).find((element) =>
            /^group tours/i.test(element.textContent.trim()),
        );
        if (!link) return false;
        return followLink(link);
    }

    // The Edit group tour dialog (#796): on an opened group-tour Schedule, every Shift is a group
    // tour's, so the first "Edit" button is a group tour's.
    function openEditGroupTour() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /^edit$/i.test(element.textContent.trim()));
        return clickAndWaitFor(button, () => openDialog());
    }

    // The Delete group tour confirmation (#796): the first group tour's Delete opens an alert
    // dialog naming everyone signed up. Shot open, never confirmed.
    function openDeleteGroupTour() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /^delete$/i.test(element.textContent.trim()));
        return clickAndWaitFor(button, () => document.querySelector('[role="alertdialog"]'));
    }

    // A group tour's Substitute dialog (#798): the persona's own seat on an upcoming group tour.
    // The picker's Members arrive by a partial reload, so wait for the picker to enable.
    function openSubstituteDialog() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /^substitute$/i.test(element.textContent.trim()));
        return clickAndWaitFor(button, () => openDialog()?.querySelector('#substitute-member:not([disabled])'));
    }

    // The Correct Earned dialog (#797): the first group tour's pencil beside its Earned line.
    function openCorrectEarned() {
        const button = document.querySelector('button[aria-label="Correct Earned"]');
        return clickAndWaitFor(button, () => openDialog());
    }

    // The by-Tour qualification screen (#789): follow the Tours card's "Dinosaurs" link. A Tour's
    // id is not stable across seeds, so the script cannot `nav` to it.
    function openTourQualifications() {
        const link = Array.from(document.querySelectorAll('a[href*="/tours/"]')).find((element) => element.textContent.trim() === 'Dinosaurs');
        if (!link) return false;
        return followLink(link);
    }

    // The by-Tour screen's Add dialog: the Member picker and today's Last vet date.
    function openAddQualification() {
        const button = Array.from(document.querySelectorAll('button')).find((element) => /^add$/i.test(element.textContent.trim()));
        return clickAndWaitFor(button, () => openDialog());
    }

    // The by-Member qualification screen (#789): follow the first Member's name on a Tour's page.
    function openMemberQualifications() {
        const link = document.querySelector('a[href*="/tours/members/"]');
        if (!link) return false;
        return followLink(link);
    }

    // The Sign-ups section on the Group Settings tab (#1075), topped by Self-serve shifts (#590,
    // ADR-0026 §1): its On/Off switch and the minutes-per-unit field.
    function showSelfServeSettings() {
        return showSettingsSection('sign-ups');
    }

    // The off-site station's Edit window (#587, #1077, ADR-0026 §4): the GI demo's event station
    // (DemoSeeder::GI_OFF_SITE_STATION), its Off-site box checked. Opened, never saved.
    function showOffSiteStation() {
        const button = document.querySelector('#shift-kinds button[aria-label="Edit CNE"]');
        return clickAndWaitFor(button, () => openDialog());
    }

    // Choose the off-site station as the Kind in the open New shift dialog. The dialog does not
    // mark which kind is off-site, so pick the GI demo's event station by name
    // (DemoSeeder::GI_OFF_SITE_STATION). The select is a native v-model, so fire `change`.
    function chooseOffSiteKind() {
        const select = document.getElementById('shift-kind');
        const option = select && Array.from(select.options).find((element) => element.textContent.trim() === 'CNE');
        if (!option) return false;
        select.value = option.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        return settle();
    }

    // The Sign-ups section on the Group Settings tab (#1075), holding Choose who can sign up (#1012).
    function showChooseWhoCanSignUp() {
        return showSettingsSection('sign-ups');
    }

    // In the open New shift dialog, set Audience to Chosen groups, then add the seeded MIS list
    // (#1012). Both selects are native v-models, so fire `change` and let Vue settle between them.
    // The Groups box scrolls on its own and holds about seven rows, so scroll it to the ticked row
    // that shows the most ticked rows below it. Then scroll the dialog down to the box's foot, so
    // Audience stays in the shot above it (#1015).
    async function chooseChosenGroupsWithMis() {
        if (!(await pickChosenGroupsWithMis())) return false;
        const fieldset = document.querySelector('[role="dialog"] fieldset');
        const box = fieldset?.querySelector('.overflow-y-auto');
        if (!box) return false;
        const boxTop = box.getBoundingClientRect().top - box.scrollTop;
        const checkedRows = Array.from(box.querySelectorAll('label'))
            .filter((row) => row.querySelector('[data-state="checked"]'))
            .map((row) => row.getBoundingClientRect())
            .map((rect) => ({ top: rect.top - boxTop, bottom: rect.bottom - boxTop }));
        if (checkedRows.length === 0) return false;
        const maxScroll = box.scrollHeight - box.clientHeight;
        const shown = (wanted) => {
            const start = Math.min(wanted, maxScroll);
            return checkedRows.filter((row) => row.top >= start && row.bottom <= start + box.clientHeight).length;
        };
        const best = checkedRows.reduce((winner, row) => (shown(row.top) > shown(winner.top) ? row : winner));
        box.scrollTop = best.top;
        fieldset.scrollIntoView({ block: 'end' });
        return settle();
    }

    async function pickChosenGroupsWithMis() {
        const audience = document.getElementById('shift-audience');
        if (!audience) return false;
        audience.value = 'chosen';
        audience.dispatchEvent(new Event('change', { bubbles: true }));
        await settle();
        const list = document.getElementById('shift-audience-list');
        const option = list && Array.from(list.options).find((element) => element.textContent.trim() === 'MIS');
        if (!option) return false;
        list.value = option.value;
        list.dispatchEvent(new Event('change', { bubbles: true }));
        return settle();
    }

    // Open the "Sign up for a shift" dialog a self-serve Group's Member sees on an opened Schedule
    // (#590, ADR-0026 §1). A plain click handler opens it, so a DOM click is enough.
    function openSelfServeShiftDialog() {
        return clickAndSettle(pageButtonLabelled(/^sign up for a shift$/i));
    }

    // A Shift the signed-in Member wrote for themselves — the Agenda card that carries Edit and
    // Delete (#590, ADR-0026 §1). Frames the owner's own controls before the Shift starts.
    function showMyWrittenShift() {
        return showShiftWithButton(/^edit$/i);
    }

    // Each Agenda day is a block led by an h3 such as "Tuesday, September 8", read against
    // today in the current year. A day still ahead is one whose Shifts show live controls.
    function agendaDayHeading(element) {
        return element.closest('[data-slot="card"]')?.parentElement?.querySelector('h3') ?? null;
    }

    function isUpcomingDay(heading) {
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        return new Date(`${heading.textContent.trim()} ${today.getFullYear()}`) >= today;
    }

    // The first Agenda Shift still ahead that a schedule admin can place a Member on, scrolled
    // so its day heading stays in frame.
    function showUpcomingPlaceAMember() {
        const button = Array.from(document.querySelectorAll('button'))
            .filter((element) => /^place a member$/i.test(element.textContent.trim()) && outsideMySignUps(element))
            .find((element) => {
                const heading = agendaDayHeading(element);
                return heading && isUpcomingDay(heading);
            });
        if (!button) return false;
        scrollUnderStickyStrip(agendaDayHeading(button), 16);
        return settle();
    }

    // The first Agenda day still ahead with a full Shift on it, scrolled so its heading stays in
    // frame. A past Shift shows its seats but no Full tag, so the overview shot starts here: the
    // day shows seats taken against capacity, and a full Shift beside one still open.
    function showUpcomingFullShift() {
        const full = Array.from(document.querySelectorAll('[data-slot="card"] *')).find((element) => {
            if (element.children.length || element.textContent.trim() !== 'Full' || !outsideMySignUps(element)) return false;
            const heading = agendaDayHeading(element);
            return heading && isUpcomingDay(heading);
        });
        if (!full) return false;
        scrollUnderStickyStrip(agendaDayHeading(full), 16);
        return settle();
    }

    // Open the picker from the Shift the previous helper framed: the first Place a member button
    // below the sticky header.
    function openPlaceAMemberDialog() {
        const button = Array.from(document.querySelectorAll('button')).find(
            (element) =>
                /^place a member$/i.test(element.textContent.trim()) &&
                outsideMySignUps(element) &&
                element.getBoundingClientRect().top > STICKY_HEADER_HEIGHT,
        );
        return clickAndSettle(button);
    }

    // The Post-shift report (#652, #656) — the section under an ended Shift's details, one entry
    // per seat. Sections are found by their heading, inside or outside the My sign-ups panel.
    function postShiftReports() {
        return Array.from(document.querySelectorAll('section')).filter((section) =>
            /^post-shift report$/i.test(section.querySelector('h4')?.textContent.trim() ?? ''),
        );
    }

    function buttonIn(root, pattern) {
        return buttonLabelled(pattern, (element) => root.contains(element));
    }

    // The comment recordOwnShift files, so showOwnSavedEntry can find its preview by text.
    const SAMPLE_COMMENT = 'A visitor asked for the nearest elevator. The floor map could show it more clearly.';

    // The viewer's own open form: the report in My sign-ups that holds a Record shift button.
    function ownPostShiftReport() {
        return postShiftReports().find((section) => !outsideMySignUps(section) && buttonIn(section, /^record shift$/i));
    }

    // Frame a report with its Shift card, so the shot shows the shift details above it.
    function frameReport(section) {
        scrollUnderStickyStrip(section.closest('[data-slot="card"]') ?? section, 16);
    }

    function showOwnPostShiftForm() {
        const section = ownPostShiftReport();
        if (!section) return false;
        frameReport(section);
        return settle();
    }

    // Type into a v-model field: set the value, then fire `input` so Vue picks it up.
    function typeInto(field, value) {
        if (!field) return false;
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
        return true;
    }

    // Fill the viewer's own form with a count and a comment, select Record shift, and wait for
    // the save. The recorded shift stays in My sign-ups until the next page load (#668), so its
    // summary is shot there (showOwnSavedEntry).
    async function recordOwnShift() {
        const section = ownPostShiftReport();
        if (!section) return false;
        typeInto(section.querySelector('input[type="number"]'), '18');
        typeInto(section.querySelector('textarea'), SAMPLE_COMMENT);
        await settle(200);
        return clickAndWaitFor(buttonIn(section, /^record shift$/i), () => !buttonLabelled(/^record shift$/i));
    }

    // The viewer's own saved entry in My sign-ups, right after the save: the one marked "(you)"
    // with "Saved.", a Last edited by line and a comment preview.
    function showOwnSavedEntry() {
        const entry = postShiftReports()
            .filter((section) => !outsideMySignUps(section))
            .flatMap((section) => Array.from(section.querySelectorAll('li')))
            .find(
                (item) => /\(you\)/.test(item.textContent) && /last edited by/i.test(item.textContent) && item.textContent.includes(SAMPLE_COMMENT),
            );
        if (!entry) return false;
        frameReport(entry.closest('section'));
        return settle();
    }

    // A schedule admin's Change on another Member's entry, outside the My sign-ups panel. The
    // viewer's own entry reads "(you)", so it is skipped and the shot shows a correction.
    function correctionChange() {
        for (const section of postShiftReports().filter(outsideMySignUps)) {
            const entry = Array.from(section.querySelectorAll('li')).find((item) => !/\(you\)/.test(item.textContent) && buttonIn(item, /^change$/i));
            if (entry) return { section, button: buttonIn(entry, /^change$/i) };
        }
        return null;
    }

    function showPostShiftChange() {
        const found = correctionChange();
        if (!found) return false;
        frameReport(found.section);
        return settle();
    }

    function openPostShiftCorrection() {
        const found = correctionChange();
        if (!found) return false;
        return clickAndWaitFor(found.button, () => /^correcting /i.test(found.section.querySelector('form p')?.textContent.trim() ?? ''));
    }

    // The roster's officer controls: Add member opens a dialog on a plain click; each row's
    // three-dot button is a Radix menu, opened through its keyboard contract.
    function openAddMemberDialog() {
        return clickAndSettle(pageButtonLabelled(/^add member$/i));
    }

    // The Add member dialog mid-pick (#873): a search typed, two Members ticked, so the shot
    // shows the chips, the ticked rows, the count on the button, and the Roles turned off.
    async function pickMembersToAdd() {
        if (!(await openAddMemberDialog())) return false;
        const dialog = document.querySelector('[role="dialog"]');
        const search = dialog?.querySelector('#add-search');
        if (!search) return false;
        typeInto(search, 'abara');
        await settle(200);
        const boxes = Array.from(dialog.querySelectorAll('ul [role="checkbox"]')).slice(0, 2);
        if (boxes.length < 2) return false;
        for (const box of boxes) {
            box.click();
            await settle(100);
        }
        return settle();
    }

    function openRosterRowMenu() {
        return openMenuFrom(document.querySelector('tbody [aria-haspopup="menu"]'));
    }

    // Open the first row's menu, then pick Manage, which opens the Manage membership dialog.
    async function openManageMembershipDialog() {
        if (!(await openRosterRowMenu())) return false;
        return clickAndSettle(menuItems().find((element) => /^manage$/i.test(element.textContent.trim())));
    }

    // The Meetings tab's New meeting control, for a Secretary or Chair.
    function openNewMeetingDialog() {
        return clickAndSettle(pageButtonLabelled(/^new meeting$/i));
    }

    // Meetings with Participants (#1201, ADR-0044). The dialog loads the Participant options
    // when it opens, so wait for them before typing; the list shows once the search has text.
    async function searchMeetingParticipants() {
        if (!(await openNewMeetingDialog())) return false;
        const input = document.getElementById('meeting-participants');
        if (!input) return false;
        await settle(800);
        typeInto(input, 'Docents');
        return waitFor(() => input.parentElement.querySelector('[role="option"]'));
    }

    // Edit on the first meeting card (the next Upcoming one), with the dialog scrolled down to
    // its Files block: the list, then Add a file (Type, File, Add file).
    async function openEditMeetingFiles() {
        if (!(await clickAndWaitFor(pageButtonLabelled(/^edit$/i), () => document.getElementById('meeting-file-kind')))) return false;
        document.getElementById('meeting-file-kind').scrollIntoView({ block: 'center' });
        return settle();
    }

    // Move the next Upcoming meeting to draft: its card gains the Draft badge, Publish and Delete.
    function moveMeetingToDraft() {
        return clickAndWaitFor(pageButtonLabelled(/^move to draft$/i), () => pageButtonLabelled(/^publish$/i));
    }

    // Publish the draft again, so the run leaves the demo data as it found it.
    function publishMeeting() {
        return clickAndWaitFor(pageButtonLabelled(/^publish$/i), () => pageButtonLabelled(/^move to draft$/i));
    }

    // Copy on the first meeting card: the Copy meeting dialog, prefilled with a blank date.
    function openCopyMeetingDialog() {
        return clickAndWaitFor(pageButtonLabelled(/^copy$/i), () => document.getElementById('meeting-participants'));
    }

    // The Overview tab's About Us edit control, for a Secretary or Chair. It is a plain v-if
    // toggle, not a Radix overlay, so a DOM click reveals the text box, Save, and Cancel.
    function openAboutEditForm() {
        return clickAndSettle(buttonLabelled(/^edit$/i));
    }

    // The How to join card's edit control (#867), the same v-if toggle. Its Edit sits inside
    // the card's fixed #how-to-join anchor, so the About Us Edit above it is never picked.
    function openHowToJoinEditForm() {
        const card = document.getElementById('how-to-join');
        if (!card) return false;
        card.scrollIntoView({ block: 'center' });
        return clickAndSettle(buttonLabelled(/^edit$/i, (element) => card.contains(element)));
    }

    // Scroll the Overview just far enough to bring the How to join card (#867) up from below the
    // fold, so the description, the officers, and At a glance stay in the shot above it.
    function showHowToJoinCard() {
        const card = document.getElementById('how-to-join');
        if (!card) return false;
        card.scrollIntoView({ block: 'end' });
        window.scrollBy(0, 24);
        return settle();
    }

    // The banner picker on the Group header, for a Secretary or Chair. A reka-ui Dialog whose
    // trigger opens on a DOM click, so it comes through clickAndSettle like the other dialogs.
    function openBannerPicker() {
        return clickAndSettle(buttonLabelled(/^change banner$/i));
    }

    // The first Shift the viewer can still take a seat on — the one whose card shows Sign up.
    function showFirstOpenShift() {
        return showShiftWithButton(/^sign up$/i);
    }

    // The first Shift the viewer holds a seat on — the one whose card shows Drop.
    function showMyShift() {
        return showShiftWithButton(/^drop$/i);
    }

    // The open dialog: the email composer sheet (from the Email menu or the Message button),
    // the News post sheet, or any other open dialog.
    function openDialog() {
        return document.querySelector('[role="dialog"]');
    }

    // Write `html` into the open dialog's rich text body. The body is a contenteditable that
    // emits on `input`, so it gets its value and then the event. False when there is no body.
    function fillRichBody(html) {
        const body = openDialog()?.querySelector('[contenteditable="true"]');
        if (!body) return false;
        body.innerHTML = html;
        body.dispatchEvent(new Event('input', { bubbles: true }));
        return true;
    }

    function dialogButtonLabelled(pattern) {
        return buttonLabelled(pattern, (element) => openDialog()?.contains(element));
    }

    // Open the "Email ▾" menu, a Radix menu, and wait for its Audiences to load: the menu
    // fetches them, with their counts, the first time it opens. Enter toggles the menu, so a
    // menu a previous step left open is left alone.
    function openEmailMenu() {
        const trigger = Array.from(document.querySelectorAll('[aria-haspopup="menu"]')).find((element) =>
            /^email$/i.test(element.textContent.trim()),
        );
        if (!trigger) return false;
        if (trigger.getAttribute('aria-expanded') !== 'true') pressEnterOn(trigger);
        return waitFor(() => menuItems().length);
    }

    // Open the menu, pick the Audience whose name matches, and wait for the composer's To field
    // to fill. The name is an item's first span; its count is the second.
    async function pickAudience(pattern) {
        if (!(await openEmailMenu())) return false;
        const item = menuItems().find((element) => pattern.test((element.querySelector('span') ?? element).textContent.trim()));
        return clickAndWaitFor(item, () => openDialog()?.querySelector('button[aria-label^="Remove "]'));
    }

    function openWholeGroupComposer() {
        return pickAudience(/^whole group$/i);
    }

    // The officer Audience reads "The group’s Executive" (#1198).
    function openExecutiveComposer() {
        return pickAudience(/executive$/i);
    }

    // "Pick people…" opens the composer on an empty To field with the roster panel open.
    async function openHandPickComposer() {
        if (!(await openEmailMenu())) return false;
        const item = menuItems().find((element) => /^pick people/i.test(element.textContent.trim()));
        return clickAndWaitFor(item, () => openDialog()?.querySelector('input'));
    }

    // Remove the first name from the To field, so the Audience name gains its "1 removed" note.
    function removeFirstRecipient() {
        return clickAndSettle(openDialog()?.querySelector('button[aria-label^="Remove "]'));
    }

    // The profile header's Message button opens the composer on its one fixed recipient.
    function openMessageComposer() {
        return clickAndWaitFor(buttonLabelled(/^message\b/i), () => dialogButtonLabelled(/^next$/i));
    }

    function goToMessageStep() {
        return clickAndWaitFor(dialogButtonLabelled(/^next$/i), () => document.getElementById('composer-subject'));
    }

    // Fill the Message step as a sender would. The subject is a v-model input, so it gets its
    // value and then the `input` event; the body goes through fillRichBody.
    function writeSampleEmail() {
        const subject = document.getElementById('composer-subject');
        if (!subject) return false;
        subject.value = 'Spring training dates';
        subject.dispatchEvent(new Event('input', { bubbles: true }));
        const filled = fillRichBody(
            '<p>Hello,</p><p>The spring training sessions are now on the Schedule. Please sign up for one session by the end of the month.</p><p>Thank you!</p>',
        );
        if (!filled) return false;
        return settle();
    }

    // Attach a stand-in PDF through the hidden file input, as the file picker would.
    function attachSampleFile() {
        const input = openDialog()?.querySelector('input[type="file"]');
        if (!input) return false;
        const transfer = new DataTransfer();
        transfer.items.add(new File([new Uint8Array(250 * 1024)], 'Spring training schedule.pdf', { type: 'application/pdf' }));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return settle();
    }

    // Send for real and wait for the Sent step. The local app queues the mail, so a shoot
    // leaves pending Deliveries until the queue drains.
    function sendEmail() {
        return clickAndWaitFor(dialogButtonLabelled(/^send$/i), () => dialogButtonLabelled(/^done$/i));
    }

    // The avatar menu in the top bar, which holds My Profile, Mail status, and Log out.
    function openAccountMenu() {
        return openMenuFrom(document.querySelector('button[aria-label="Account menu"]'));
    }

    // The Role-switcher's menu trigger: the detective button when idle, "Switch ▾" while active.
    function openRoleSwitcher() {
        return openMenuFrom(document.querySelector('button[aria-label="Impersonate (dev)"]') ?? buttonLabelled(/^switch\b/i));
    }

    // Become Amara Abara, the Persona the Member walkthroughs shoot as, and wait for the active
    // toolbar. The pick posts through Inertia, so the page reloads its props in place.
    async function becomeAmaraAbara() {
        if (!(await openRoleSwitcher())) return false;
        const item = menuItems().find((element) => /amara abara/i.test(element.textContent));
        return clickAndWaitFor(item, () => buttonLabelled(/^stop$/i));
    }

    // Stop impersonating, so the runner leaves the operator signed in as themself.
    function stopImpersonating() {
        return clickAndWaitFor(buttonLabelled(/^stop$/i), () => !buttonLabelled(/^stop$/i));
    }

    // The Document library on a Group's Documents tab (#719, #729, ADR-0030). Folder rows link
    // into `/groups/<slug>/documents/folders/<id>`; a seeded Folder's id is not stable, so a
    // script follows a Folder link by its name instead of naming its permalink.
    function openFolderNamed(name) {
        const link = Array.from(document.querySelectorAll('tbody a[href*="/documents/folders/"]')).find(
            (element) => element.textContent.trim() === name,
        );
        return link ? followLink(link) : false;
    }

    function openWorldCultureFolder() {
        return openFolderNamed('World Culture');
    }

    function openEgyptAndNubiaFolder() {
        return openFolderNamed('Ancient Egypt & Nubia');
    }

    // Scroll a Document category's section (or Other's) under the sticky strip, by its heading.
    function showSectionHeaded(name) {
        const heading = Array.from(document.querySelectorAll('section h3')).find((element) => element.textContent.trim() === name);
        if (!heading) return false;
        scrollUnderStickyStrip(heading.closest('section'), 16);
        return settle();
    }

    function showOtherSection() {
        return showSectionHeaded('Other');
    }

    // The Category filter is a Radix Select: Enter on the trigger opens it, Enter on an option
    // picks it. Picking a Document category reloads the page with `?category=<id>`.
    function openCategoryFilter() {
        if (!pressEnterOn(document.querySelector('[aria-label="Filter by category"]'))) return false;
        return waitFor(() => document.querySelector('[role="option"]'));
    }

    async function filterByEgyptAndNubia() {
        if (!(await openCategoryFilter())) return false;
        const option = Array.from(document.querySelectorAll('[role="option"]')).find((element) => element.textContent.trim() === 'Egypt & Nubia');
        if (!option) return false;
        option.focus();
        option.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        return waitFor(() => location.search.includes('category='));
    }

    // A Librarian's controls. New folder and Categories open dialogs on a DOM click; each row's
    // actions button is a Radix menu, opened through its keyboard contract.
    function openNewFolderDialog() {
        return clickAndSettle(buttonLabelled(/^new folder$/i));
    }

    function openCategoriesDialog() {
        return clickAndSettle(buttonLabelled(/^manage categories$/i));
    }

    function openAddDocumentDialog() {
        return clickAndSettle(buttonLabelled(/^add document$/i));
    }

    // The Categories dialog's delete button for its first Document category, which asks first.
    async function openDeleteCategoryDialog() {
        if (!(await openCategoriesDialog())) return false;
        return clickAndWaitFor(openDialog()?.querySelector('button[aria-label^="Delete "]'), () => document.querySelector('[role="alertdialog"]'));
    }

    function openFolderMenu() {
        return openMenuFrom(document.querySelector('tbody [aria-haspopup="menu"][aria-label^="Actions for"]'));
    }

    // The first top-level Folder's Edit dialog: its name, Who can read it, and its Category.
    async function openFolderEditDialog() {
        if (!(await openFolderMenu())) return false;
        return clickAndSettle(menuItems().find((element) => /^edit$/i.test(element.textContent.trim())));
    }

    // The first Document row's actions menu. Folder rows come first, so skip any row that
    // holds a Folder link. At the root the first Document sits in Other, below the categories,
    // so its section is scrolled under the sticky strip first.
    function documentRow() {
        return Array.from(document.querySelectorAll('tbody tr')).find(
            (row) => !row.querySelector('a[href*="/documents/folders/"]') && row.querySelector('[aria-haspopup="menu"]'),
        );
    }

    async function openDocumentMenu() {
        const row = documentRow();
        if (!row) return false;
        scrollUnderStickyStrip(row.closest('section') ?? row);
        await settle();
        return openMenuFrom(row.querySelector('[aria-haspopup="menu"]'));
    }

    async function openMoveDocumentDialog() {
        if (!(await openDocumentMenu())) return false;
        return clickAndSettle(menuItems().find((element) => /^move$/i.test(element.textContent.trim())));
    }

    // ── DMV Settings › Stewardships (#846, ADR-0036 §7) ─────────────────────

    // The Org-wide sender card: its holders, last change and tick rows.
    function showOrgWideSender() {
        return showCardTitled(/^org-wide sender/i);
    }

    // Tick the first Group not yet an org-wide sender, then wait for the server's preview of
    // who gains the authority. A draft only: nothing saves until the card's Save.
    async function previewOrgWideSender() {
        const card = cardTitled(/^org-wide sender/i);
        if (!card) return false;
        scrollUnderStickyStrip(card, 16);
        const box = card.querySelector('[role="checkbox"][data-state="unchecked"]');
        return clickAndWaitFor(box, () => /Gain the authority \(\d+\)/.test(card.textContent));
    }

    // ── DMV Settings › Groups (#845, ADR-0036 §2-§5) ────────────────────────

    // The button whose trimmed text matches `pattern`.
    function buttonMatching(pattern) {
        return Array.from(document.querySelectorAll('button')).find((element) => pattern.test(element.textContent.trim()));
    }

    // The tree's Create a Group dialog, opened through the button's DOM click() (Radix). Parent
    // stays disabled until a section is chosen (#850), so choose Programs: Parent then enables on
    // that section's subtree. The select is a native v-model, so fire `change`. Never submitted.
    async function openCreateGroupDialog() {
        if (!(await clickAndSettle(buttonMatching(/^create a group$/i)))) return false;
        const select = document.getElementById('new-group-section');
        const option = select && Array.from(select.options).find((element) => element.textContent.trim() === 'Programs');
        if (!option) return false;
        select.value = option.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        return settle();
    }

    // The structure form's Capabilities card, with its record counts.
    function showCapabilities() {
        return showCardTitled(/^capabilities/i);
    }

    // The Archive card at the end of the form, or the archived banner's Unarchive.
    function showArchiveSection() {
        const button = buttonMatching(/^(archive this group|unarchive)$/i);
        if (!button) return false;
        scrollUnderStickyStrip(button.closest('[data-slot="card"]') ?? button.closest('[role="status"]') ?? button, 16);
        return settle();
    }

    // The archive confirmation. Shot only: the runner never confirms it.
    function openArchiveConfirm() {
        return clickAndSettle(buttonMatching(/^archive this group$/i));
    }

    // ── Sub-groups for parent officers (#889, ADR-0036 §11) ─────────────────

    // The Settings tab's Sub-groups section (#1078), the last one, with its Manage sub-groups link.
    function showSubGroupsSection() {
        return showSettingsSection('sub-groups');
    }

    // The scoped Create a sub-group dialog (Radix, so a DOM click()). Fill a name and pick the
    // first parent so the Chair search shows. Never submitted.
    async function openCreateSubGroupDialog() {
        if (!(await clickAndSettle(buttonMatching(/^create a sub-group$/i)))) return false;
        const name = document.getElementById('new-sub-group-name');
        const parent = document.getElementById('new-sub-group-parent');
        if (!name || !parent) return false;
        typeInto(name, 'Tour planning');
        const option = Array.from(parent.options).find((element) => !element.disabled);
        if (!option) return false;
        parent.value = option.value;
        parent.dispatchEvent(new Event('change', { bubbles: true }));
        return settle();
    }

    // ── Verify-run helpers (#807)───────────────────────────────────────────
    // General-purpose helpers for an agent checking a branch with `/verify`
    // (.claude/skills/verify/SKILL.md), not tied to one help article.

    // Open a dialog through its button's DOM click(), the way the article helpers do.
    // Matches the first button whose trimmed text equals `text`, ignoring case.
    function clickButton(text) {
        const wanted = text.trim().toLowerCase();
        const button = Array.from(document.querySelectorAll('button')).find((element) => element.textContent.trim().toLowerCase() === wanted);
        return clickAndSettle(button);
    }

    // The current page's Inertia props. Inertia v2 renders them into a
    // <script data-page> JSON tag; older builds put them on #app's data-page attribute.
    function props() {
        const script = document.querySelector('script[data-page]');
        const raw = script ? script.textContent : document.getElementById('app')?.dataset.page;
        return raw ? JSON.parse(raw).props : null;
    }

    // A JSON request carrying the XSRF token, for refusal probes only (a 403 or a 422
    // the UI never lets you send). Drive real writes through the UI. Returns the status
    // and the parsed body (text when the body is not JSON).
    async function request(method, url, body) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: csrfHeaders(),
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        const text = await response.text();
        let parsed = text;
        try {
            parsed = JSON.parse(text);
        } catch {
            // Not JSON; keep the text.
        }
        return { status: response.status, body: parsed };
    }

    // Set a form control and fire the event its v-model listens for.
    function setControl(element, value, eventName = 'input') {
        element.value = value;
        element.dispatchEvent(new Event(eventName, { bubbles: true }));
    }

    // Fill the Invitation form, dated two weeks out so the Invitation stays Open whenever it
    // is shot. TimeField's hour selects carry the ids; a picked hour sets the minutes to :00.
    async function fillSampleInvitation() {
        const field = (id) => document.getElementById(id);
        if (!field('invitation-name')) return false;
        setControl(field('invitation-name'), 'Volunteer appreciation lunch');
        setControl(field('invitation-date'), new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10));
        setControl(field('invitation-start-time'), '12', 'change');
        setControl(field('invitation-end-time'), '14', 'change');
        setControl(field('invitation-description'), 'Join us for lunch in the Volunteer Lounge.');
        setControl(field('invitation-guest-limit'), '40');
        buttonLabelled(/^add option$/i)?.click();
        await settle();
        setControl(document.querySelector('input[aria-label="Option name"]'), 'Museum tour after lunch');
        return settle();
    }

    // The end of the form: Guest limit, Options, and Save, below the fold on a 800 px screen.
    function showInvitationOptions() {
        const field = document.getElementById('invitation-guest-limit');
        if (!field) return false;
        scrollUnderStickyStrip(field);
        return settle();
    }

    function saveInvitation() {
        return clickAndWaitFor(buttonLabelled(/^save$/i), () => location.pathname.endsWith('/hosting'));
    }

    // The first Hosting row's link with this label. A script's Invitation is the only row.
    function followHostingLink(pattern) {
        const link = Array.from(document.querySelectorAll('table a')).find((element) => pattern.test(element.textContent.trim()));
        return link ? followLink(link) : false;
    }

    function openInvitationGuests() {
        return followHostingLink(/^guests$/i);
    }

    function openInvitationReplies() {
        return followHostingLink(/^replies$/i);
    }

    // Pick Docents under Add a group and add it. The select holds an index, so the option is
    // found by its label. NativeSelect tells the page on the next tick, so an immediate
    // submit would still see an empty pick and do nothing.
    async function addDocentsAsGuests() {
        const select = document.getElementById('guest-audience');
        const option = Array.from(select?.options ?? []).find((element) => element.textContent.trim() === 'Docents');
        if (!option) return false;
        setControl(select, option.value, 'change');
        await settle(100);
        return clickAndWaitFor(select.closest('form').querySelector('button[type="submit"]'), () => document.querySelector('table tbody tr'));
    }

    // The composer fetches the Guests after it opens, and Next stays off until they arrive.
    function openInvitationSend() {
        return clickAndWaitFor(buttonLabelled(/^send$/i), () => {
            const next = dialogButtonLabelled(/^next$/i);
            return next && !next.disabled;
        });
    }

    function openFirstInvitation() {
        const link = document.querySelector('table a[href*="/invitations/"]');
        return link ? followLink(link) : false;
    }

    function tickFirstInvitationOption() {
        return clickAndSettle(document.querySelector('[role="checkbox"]'));
    }

    function acceptInvitation() {
        return clickAndWaitFor(buttonLabelled(/^accept$/i), () => /Your reply\s*Accepted/.test(document.body.textContent));
    }

    function openSetReplyDialog() {
        return clickAndWaitFor(buttonLabelled(/^set reply$/i), openDialog);
    }

    // The composer fetches the Accepted Guests after it opens, and Next stays off until they arrive.
    function openEmailAcceptedGuests() {
        return clickAndWaitFor(buttonLabelled(/^email accepted guests$/i), () => {
            const next = dialogButtonLabelled(/^next$/i);
            return next && !next.disabled;
        });
    }

    // Records office (#936). A seeded Member's id is not stable across seeds, so the Member
    // record opens from the list's first Edit link, not a `nav` to its permalink.
    function openFirstMemberRecord() {
        const edit = Array.from(document.querySelectorAll('table a')).find((element) => /^edit$/i.test(element.textContent.trim()));
        if (!edit) return false;
        return followLink(edit);
    }

    // The Member record's Dues section (#953): the paid-through year and its +1 button. Back off
    // by the 64 px top bar plus 16 px of air, so the section title stays in the shot.
    function showDuesSection() {
        const section = document.getElementById('dues');
        if (!section) return false;
        section.scrollIntoView({ block: 'start' });
        window.scrollBy(0, -80);
        return settle();
    }

    // The Member record's Member hours section (#1151): the Fiscal year select and the month
    // matrix. Same 80 px back-off as the Dues section.
    function showMemberHoursSection() {
        const section = document.getElementById('member-hours');
        if (!section) return false;
        section.scrollIntoView({ block: 'start' });
        window.scrollBy(0, -80);
        return settle();
    }

    // Tick a reka-ui Checkbox by its id. It toggles on a DOM click(); an already ticked box is
    // left as it is.
    function tick(id) {
        const box = document.getElementById(id);
        if (!box) return false;
        if (box.getAttribute('data-state') !== 'checked') box.click();
        return true;
    }

    // Renewal step 1 (#953): tick the code of conduct and select Next. Waits for the form page.
    async function acceptCodeOfConduct() {
        if (!tick('accept')) return false;
        await settle(200);
        return clickAndWaitFor(buttonLabelled(/^next$/i), () => location.pathname.endsWith('/renew/form'));
    }

    // Renewal step 2 (#953): save the form as the reader would, so the skills, payment and
    // My Profile shots show a renewed Member. Ticks both confirm boxes, keeps one placement,
    // and picks the Active category, so the flow goes on to skills. A blank expiry (the form
    // blanks a past one) gets a date next year. Waits for the skills page.
    async function saveRenewalForm() {
        if (!tick('membership_number_confirmed') || !tick('emergency_verified')) return false;
        if (!document.querySelector('[id^="placement-"][data-state="checked"]')) tick('placement-0');
        const expiry = document.getElementById('membership_expiry');
        if (expiry && !expiry.disabled && !expiry.value) typeInto(expiry, `${new Date().getFullYear() + 1}-06-01`);
        // The section around the select carries the id `category` too, so name the select.
        const category = document.querySelector('select#category');
        if (!category) return false;
        category.value = 'Active';
        category.dispatchEvent(new Event('change', { bubbles: true }));
        await settle(200);
        return clickAndWaitFor(buttonLabelled(/^save$/i), () => location.pathname.endsWith('/renew/skills'));
    }

    // My Profile (#953): the ROM membership block with the paid-through and renewal years. Its
    // heading has no id, so find it by its English text and centre it.
    function showRomMembership() {
        const heading = Array.from(document.querySelectorAll('h3')).find((element) => /^rom membership$/i.test(element.textContent.trim()));
        if (!heading) return false;
        heading.scrollIntoView({ block: 'center' });
        return settle();
    }

    // A Saved query's run: open the Email results dialog and wait for its recipient picker.
    function openEmailResults() {
        return clickAndWaitFor(buttonLabelled(/^email results$/i), () => document.getElementById('email-results-recipients'));
    }

    // Remove personal data: type the previewed Total back, as the reader does before the run.
    // The run itself is never selected: it blanks the demo Members for good.
    function typeRemovalTotal() {
        const total = document.body.textContent.match(/Total:\s*(\d+)/);
        if (!total) return false;
        typeInto(document.getElementById('removal-confirm'), total[1]);
        return settle();
    }

    // The Deceased list: open Delete on the first row and type the last name back. Delete in
    // the dialog is never selected.
    async function openFirstDeleteDialog() {
        const deleteIn = (row) => buttonLabelled(/^delete$/i, (button) => row.contains(button));
        const row = Array.from(document.querySelectorAll('tbody tr')).find(deleteIn);
        if (!row) return false;
        // The name cell reads "Last, First".
        const lastName = row.querySelector('td').textContent.split(',')[0].trim();
        const field = () => document.getElementById('records-delete-last-name');
        if (!(await clickAndWaitFor(deleteIn(row), field))) return false;
        typeInto(field(), lastName);
        return settle();
    }

    // My Calendar (#1049): switch to the Calendar view. The toggle is two plain buttons, so a
    // DOM click works; the page remembers the choice in localStorage, which login clears.
    function showMyCalendarGrid() {
        return clickAndWaitFor(
            buttonLabelled(/^calendar$/i, (button) => button.hasAttribute('aria-pressed')),
            () => document.querySelector('section[aria-label$="by month"]'),
        );
    }

    // My Calendar: back to the Agenda, so the steps after a Calendar shot list cards again.
    function showMyCalendarAgenda() {
        return clickAndWaitFor(
            buttonLabelled(/^agenda$/i, (button) => button.hasAttribute('aria-pressed')),
            () => document.querySelector('section[aria-label$="by day"]'),
        );
    }

    // My Calendar's Calendar view: open the day sheet of the busiest day in the grid (the
    // first one on a tie). A day with entries is a button whose label ends in the count.
    function openMyCalendarDay() {
        const days = Array.from(document.querySelectorAll('section[aria-label$="by month"] button[aria-label]'));
        const count = (button) => Number((button.getAttribute('aria-label').match(/(\d+) entr/) ?? [0, 0])[1]);
        const busiest = days.reduce((best, button) => (best === null || count(button) > count(best) ? button : best), null);
        return clickAndWaitFor(busiest, () => document.querySelector('[role="dialog"]'));
    }

    // My Calendar's Show filter, a reka-ui Select: it opens on the keyboard contract.
    function openMyCalendarFilter() {
        if (!pressEnterOn(document.getElementById('my-calendar-filter'))) return false;
        return waitFor(() => document.querySelector('[role="option"]'));
    }

    // Step My Calendar one month forward. The path stays /calendar and only the query moves,
    // so wait on the search string, not the pathname.
    function stepMyCalendarForward() {
        const from = location.search;
        const link = document.querySelector('a[aria-label="Next month"]');
        return clickAndWaitFor(link, () => location.search !== from);
    }

    // The Objects tab (#1064, ADR-0039 §3): the Objects | Favourites switch, framed at the top of
    // the shot so the list and the selected Object's detail (or the Favourites table) fill it.
    function showObjectsSwitch() {
        const nav = document.querySelector('nav[aria-label="Show"]');
        if (!nav) return false;
        scrollUnderStickyStrip(nav, 16);
        return settle();
    }

    // Type into the Objects tab's search box, then frame the tab. The list filters as you type.
    async function searchObjects(value) {
        if (!typeInto(document.querySelector('input[aria-label="Search objects"]'), value)) return false;
        await settle();
        return showObjectsSwitch();
    }

    // The demo's one Unavailable Object (DemoSeeder::GALLERY_INTERPRETER_UNAVAILABLE), found by search
    // so its row and its Unavailable badge sit beside its detail.
    function searchMeteorite() {
        return searchObjects('meteor');
    }

    function searchAmethyst() {
        return searchObjects('amethyst');
    }

    // A short list, so the Archived (1) line shows under it. "shell" keeps three rows.
    function showArchivedUnderShortList() {
        return searchObjects('shell');
    }

    // Select an Object link (an Inertia visit to ?object=<id>), wait for its detail, then frame the tab.
    async function selectObject(link) {
        if (!link) return false;
        const from = location.search;
        link.click();
        if (!(await waitFor(() => location.search !== from && document.querySelector('section[aria-labelledby^="object-"]')))) return false;
        return showObjectsSwitch();
    }

    // The first Object left in the (searched) list.
    function openFirstObject() {
        return selectObject(document.querySelector('ul li a[href*="object="]'));
    }

    // Open the closed Archived (n) line under the list, then select its first Object.
    function openArchivedObject() {
        const details = Array.from(document.querySelectorAll('details')).find((element) =>
            /^archived/i.test(element.querySelector('summary')?.textContent.trim() ?? ''),
        );
        if (!details) return false;
        details.open = true;
        return selectObject(details.querySelector('a[href*="object="]'));
    }

    function openAddFavouriteDialog() {
        return clickAndSettle(buttonLabelled(/^add your favourite$/i));
    }

    function openAddObjectDialog() {
        return clickAndSettle(buttonLabelled(/^add object$/i));
    }

    // Mark Unavailable asks the server how many upcoming sign-ups carry the Object, then opens the
    // confirm with that count. Shot only: the runner never confirms it.
    function openMarkUnavailableConfirm() {
        return clickAndWaitFor(buttonLabelled(/^mark unavailable$/i), () => document.querySelector('[role="alertdialog"]'));
    }

    // ── Communications and Flash Messages (#1163, ADR-0043) ─────────────────────────────────

    // Scroll the Flash Messages section of Communications to the top of the shot.
    function showFlashMessagesSection() {
        const section = document.getElementById('flash-messages');
        if (!section) return false;
        scrollUnderStickyStrip(section, 16);
        return settle();
    }

    // Open the New Flash Message dialog through its button's DOM click().
    function openNewFlashMessageDialog() {
        return clickAndWaitFor(buttonLabelled(/^new flash message$/i), () => document.querySelector('[role="dialog"]'));
    }

    // Start a new visit as the signed-in Persona, so the Flash Messages pop-up opens on the next
    // page (ADR-0043 §5). The pop-up shows on the first page after a sign-in. The runner's login()
    // follows its redirect to the dashboard, and that fetched page uses up the visit. So sign out,
    // then sign in again without following the redirect. Uses the seeded dev password.
    async function startNewVisit() {
        const email = props()?.auth?.user?.email;
        if (!email) return false;
        await fetch('/logout', { method: 'POST', credentials: 'same-origin', headers: csrfHeaders() });
        await fetch('/login', { credentials: 'same-origin' });
        const response = await fetch('/login', {
            method: 'POST',
            credentials: 'same-origin',
            redirect: 'manual',
            headers: csrfHeaders(),
            body: JSON.stringify({ email, password: 'password' }),
        });
        return response.type === 'opaqueredirect' || response.ok;
    }

    // Wait for the Flash Messages pop-up to open on the page.
    function waitForFlashPopup() {
        return waitFor(() => document.querySelector('[role="dialog"] article[data-flash-message]'));
    }

    // Choose Don't show again on the first message in the pop-up; its Undo line replaces it.
    function hideFirstFlashMessage() {
        const button = buttonLabelled(/^don't show again$/i, (element) => element.closest('[role="dialog"]'));
        return clickAndWaitFor(button, () => buttonLabelled(/^undo$/i, (element) => element.closest('[role="dialog"]')));
    }

    // Undo the hide, so the demo data is as it was before the shot.
    function undoFlashMessage() {
        return clickAndSettle(buttonLabelled(/^undo$/i, (element) => element.closest('[role="dialog"]')));
    }

    // People records (#1216; #1208, #1210, #1212, #1213, #1215, ADR-0038 §4, §5, §16).

    // Emergency information: a last-name start typed into the search, which filters on the client.
    function searchEmergencyLastName() {
        if (!typeInto(document.getElementById('emergency-search'), 'Ch')) return false;
        return settle();
    }

    // Add donor with the Donor Persona's names typed, so Already on file lists her, flagged as
    // already on the roster. The matches come by partial reload a beat after the last key.
    async function searchDonorMatches() {
        if (!(await clickAndWaitFor(pageButtonLabelled(/^add donor$/i), () => document.getElementById('new-donor-first_name')))) return false;
        typeInto(document.getElementById('new-donor-first_name'), 'Harriet');
        typeInto(document.getElementById('new-donor-last_name'), 'Osei');
        return waitFor(() => /already on file/i.test(document.querySelector('[role="dialog"]')?.textContent ?? ''));
    }

    // The Donor Persona's roster row, found by her last name.
    function donorRow() {
        return Array.from(document.querySelectorAll('tbody tr')).find((row) => row.textContent.includes('Osei'));
    }

    function openDonorRowMenu() {
        return openMenuFrom(donorRow()?.querySelector('[aria-haspopup="menu"]'));
    }

    // Her row menu, then Donations, which opens the membership's Donations dialog.
    async function openDonorDonations() {
        if (!(await openDonorRowMenu())) return false;
        return clickAndSettle(menuItems().find((element) => /^donations$/i.test(element.textContent.trim())));
    }

    // One click on the Last donation heading: newest first.
    function sortByLastDonation() {
        return clickAndSettle(pageButtonLabelled(/^last donation/i));
    }

    // My Hours: frame the viewer's own Donations section.
    function showOwnDonations() {
        const heading = Array.from(document.querySelectorAll('h2')).find((element) => element.textContent.trim() === 'Donations');
        if (!heading) return false;
        scrollUnderStickyStrip(heading.closest('section') ?? heading, 16);
        return settle();
    }

    // Add member on the Current list, with the Donor Persona's names typed so Already in the
    // records lists her record, and Active picked as the starting Category.
    async function searchAddMemberMatches() {
        if (!(await clickAndWaitFor(pageButtonLabelled(/^add member$/i), () => document.getElementById('add-member-first-name')))) return false;
        typeInto(document.getElementById('add-member-first-name'), 'Harriet');
        typeInto(document.getElementById('add-member-last-name'), 'Osei');
        setControl(document.getElementById('add-member-category'), 'active', 'change');
        return waitFor(() => /already in the records/i.test(document.querySelector('[role="dialog"]')?.textContent ?? ''));
    }

    window.__help = {
        openFirstMemberRecord,
        openEmailResults,
        typeRemovalTotal,
        openFirstDeleteDialog,
        fillSampleInvitation,
        showInvitationOptions,
        saveInvitation,
        openInvitationGuests,
        openInvitationReplies,
        addDocentsAsGuests,
        openInvitationSend,
        openFirstInvitation,
        tickFirstInvitationOption,
        acceptInvitation,
        openSetReplyDialog,
        openEmailAcceptedGuests,
        login,
        clickButton,
        props,
        request,
        openHelpMenu,
        openLanguageSwitcher,
        openNewsComposer,
        fillNewsComposer,
        openOwnPostMenu,
        openFirstPostPage,
        showGroupNewsCard,
        openFirstSchedule,
        openCurrentMonthSchedule,
        showScheduleList,
        openAnotherMembersProfile,
        showNoEmailControl,
        openBrowseGroups,
        showFirstOpenShift,
        showMyShift,
        openDraftSchedule,
        openWayfindingSchedule,
        openLastMonthSchedule,
        showNewScheduleButton,
        openNewScheduleDialog,
        openNewShiftDialog,
        openBulkShiftsDialog,
        revealNewKind,
        showShiftReminders,
        showEmptyDeskAlert,
        showShiftKinds,
        showChooseWhoCanSignUp,
        chooseChosenGroupsWithMis,
        showTours,
        showTourRules,
        showGroupTours,
        openAddBookingType,
        openAddGroupTour,
        openGroupTourSchedule,
        openEditGroupTour,
        openDeleteGroupTour,
        openSubstituteDialog,
        openCorrectEarned,
        openTourQualifications,
        openAddQualification,
        openMemberQualifications,
        showSelfServeSettings,
        showOffSiteStation,
        chooseOffSiteKind,
        openSelfServeShiftDialog,
        showMyWrittenShift,
        showUpcomingPlaceAMember,
        showUpcomingFullShift,
        openPlaceAMemberDialog,
        showOwnPostShiftForm,
        recordOwnShift,
        showOwnSavedEntry,
        showPostShiftChange,
        openPostShiftCorrection,
        openAddMemberDialog,
        pickMembersToAdd,
        openRosterRowMenu,
        openManageMembershipDialog,
        openNewMeetingDialog,
        searchMeetingParticipants,
        openEditMeetingFiles,
        moveMeetingToDraft,
        publishMeeting,
        openCopyMeetingDialog,
        openAboutEditForm,
        openHowToJoinEditForm,
        showHowToJoinCard,
        openBannerPicker,
        openEmailMenu,
        openWholeGroupComposer,
        openExecutiveComposer,
        openHandPickComposer,
        removeFirstRecipient,
        openMessageComposer,
        goToMessageStep,
        writeSampleEmail,
        attachSampleFile,
        sendEmail,
        openAccountMenu,
        openRoleSwitcher,
        becomeAmaraAbara,
        stopImpersonating,
        openWorldCultureFolder,
        openEgyptAndNubiaFolder,
        showOtherSection,
        openCategoryFilter,
        filterByEgyptAndNubia,
        openNewFolderDialog,
        openCategoriesDialog,
        openAddDocumentDialog,
        openDeleteCategoryDialog,
        openFolderMenu,
        openFolderEditDialog,
        openDocumentMenu,
        openMoveDocumentDialog,
        showOrgWideSender,
        previewOrgWideSender,
        openCreateGroupDialog,
        showCapabilities,
        showArchiveSection,
        openArchiveConfirm,
        showSubGroupsSection,
        openCreateSubGroupDialog,
        showDuesSection,
        showMemberHoursSection,
        acceptCodeOfConduct,
        saveRenewalForm,
        showRomMembership,
        showMyCalendarGrid,
        showMyCalendarAgenda,
        openMyCalendarDay,
        openMyCalendarFilter,
        stepMyCalendarForward,
        showObjectsSwitch,
        searchMeteorite,
        searchAmethyst,
        openFirstObject,
        openArchivedObject,
        showArchivedUnderShortList,
        openAddFavouriteDialog,
        openAddObjectDialog,
        openMarkUnavailableConfirm,
        showFlashMessagesSection,
        openNewFlashMessageDialog,
        startNewVisit,
        waitForFlashPopup,
        hideFirstFlashMessage,
        undoFlashMessage,
        searchEmergencyLastName,
        searchDonorMatches,
        openDonorRowMenu,
        openDonorDonations,
        sortByLastDonation,
        showOwnDonations,
        searchAddMemberMatches,
    };
})();
