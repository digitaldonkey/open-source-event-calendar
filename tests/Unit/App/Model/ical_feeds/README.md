# ICS test feeds

Sample feeds for the ICS import/export tests (`tests/Unit/App/Model/Ics*Test.php`). They double as feeds you can
subscribe to from a real calendar client, e.g.
`https://ddev-wordpress.ddev.site/wp-content/plugins/open-source-event-calendar/tests/Unit/App/Model/ical_feeds/google_cycling_halifax.ics`.

## Provider exports: scenario list

To check how the plugin reads what real calendar producers write, create the **same events** in each provider,
export them, and add the file here as `provider_<name>.ics`. Providers:

- Google Calendar (web)
- Microsoft Outlook.com / Microsoft 365 (web), and Outlook desktop if available
- Apple iCloud Calendar
- Proton Calendar
- Fastmail
- Thunderbird
- Nextcloud Calendar

### Settings before you start

- Create a **new, empty calendar** named `OSEC test` (export only that one).
- Set the calendar's own time zone to **America/New_York** where the provider has one, so it differs from the
  site's time zone. The individual events below name their own zones.
- Year: use **next year** (dates below as `YYYY`), so the feed stays current for a while.
- No attendees, no invitations, no reminders unless a scenario says so.

### Events

Title each event exactly as given, so the test can find it.

1. **`S01 Timed Berlin`**: `YYYY-06-15 18:00-19:30`, time zone **Europe/Berlin**.
2. **`S02 Timed London summer`**: `YYYY-07-10 13:00-14:00`, time zone **Europe/London**.
3. **`S03 Timed London winter`**: `YYYY-01-20 13:00-14:00`, time zone **Europe/London**.
4. **`S04 Timed Tokyo`**: `YYYY-03-05 09:00-10:00`, time zone **Asia/Tokyo**.
5. **`S05 Across spring DST`**: `YYYY-03-28 23:00` to `YYYY-03-29 04:00`, **Europe/Berlin** (crosses the change).
6. **`S06 Near midnight`**: `YYYY-05-02 23:30` to `YYYY-05-03 00:15`, **America/New_York**.
7. **`S07 All-day single`**: all day `YYYY-04-14`.
8. **`S08 All-day multi-day`**: all day `YYYY-08-03` to `YYYY-08-05` (three days).
9. **`S09 Weekly until`**: every Wednesday 18:00-19:00 **America/New_York**, from `YYYY-03-04` until `YYYY-05-27`
   (crosses the US DST change).
   - Delete the occurrence on `YYYY-03-25`.
   - Move the occurrence on `YYYY-04-15` to Thursday `YYYY-04-16` 19:00-20:00.
10. **`S10 All-day weekly`**: all-day series, every Monday from `YYYY-02-02`, **10 occurrences** (count).
    - Delete the occurrence on `YYYY-02-16`.
    - Move the occurrence on `YYYY-03-02` to Tuesday `YYYY-03-03`.
11. **`S11 Monthly last Friday`**: last Friday of each month, 12:00-13:00 **Europe/Berlin**, no end.
12. **`S12 Yearly`**: yearly all-day on `YYYY-09-30`, no end.
13. **`S13 Text`**: `YYYY-06-20 10:00-11:00`, **Europe/Berlin**, with
    - title `S13 Text - "Quotes" & 'apostrophes'`
    - description over several lines: a line with `Ümlaut ß é 漢字 🚲`, a link `https://example.org/path?a=1&b=2`,
      a line with `semicolon; comma, backslash \`, and where the provider allows it, **bold** text and a list.
14. **`S14 Location`**: `YYYY-06-21 10:00-11:00`, **Europe/Berlin**, location
    `Alexanderplatz 1, 10178 Berlin, Germany` (pick the suggested place if the provider offers one).
15. **`S15 Floating or no zone`**: if the provider can create an event without a time zone ("floating"), do so for
    `YYYY-06-22 10:00-11:00`; otherwise skip.

### Exporting

- **Google**: Settings → the calendar → "Integrate calendar" → "Secret address in iCal format". Download it (do not
  publish the URL).
- **Outlook.com / 365**: Settings → Calendar → Shared calendars → "Publish a calendar" → ICS link (choose "Can view
  all details"); download, then stop publishing.
- **iCloud**: share the calendar as "Public Calendar", download the `webcal://` link with `https://`, then stop
  sharing. (The download may be gzip-compressed.)
- **Proton**: the calendar's settings → "Export".
- **Fastmail**: Settings → Calendars → the calendar → "Export".
- **Thunderbird**: right-click the calendar → "Export Calendar…" (`.ics`).
- **Nextcloud**: the calendar's "…" menu → "Export".

### Before committing a provider file

Exports carry personal data. Replace, in the whole file:

- e-mail addresses (`ORGANIZER`, `ATTENDEE`, `X-*` properties) with `organizer@example.org`
- personal names (`CN=` parameters, `X-WR-CALNAME`, `X-WR-CALDESC`) with `OSEC test`
- secret URLs (e.g. Google's private address inside `X-*` properties) with `https://example.org/`

Keep everything else exactly as exported, including line folding, VTIMEZONE blocks, `X-*` properties and
`PRODID`: those quirks are what the test is for.
