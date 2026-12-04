# BloodBank version 1.2 - what changed and who commits what

**What it is:** a list of the upgrades made after v1.1, and how the three members put them on GitHub.

## What is new

| # | Upgrade | Where to see it |
|---|---|---|
| 1 | **Blood Banks and hospitals** with the blood they have in stock. Anyone can see the place, the phone number and the blood groups. A requester can phone the place or press *Request blood online*. | menu **Blood Banks**; admin menu **Blood banks** |
| 2 | Gender has two options: **Male** and **Female** | Register, My profile, Admin > Edit donor |
| 3 | The **description** is required, the **medical document** is optional | New blood request |
| 4 | After a donation the donor gets a **pop-up** to confirm the last donation date, is set to **Unavailable**, and becomes **Available** again by itself after **90 days (men)** / **120 days (women)** | Donor dashboard and My profile |

## How it works (short)

- **Blood banks:** two new tables, `blood_centres` and `blood_stock` (many-to-many: one centre has many blood groups). The admin keeps them up to date. They are not users, so there is no new login role.
- **Rest time:** the trigger `trg_donation_update_last_date` saves the date and sets `donors.unavailable_until`. The small function `release_rested_donors()` in `config/database.php` switches donors back to Available when that day has passed. It runs on every page, so no scheduled job is needed.
- **Why not a MySQL EVENT?** XAMPP keeps the event scheduler switched off, so an EVENT would silently never run.

## Database: two ways

- **Fresh start:** import `database/bloodbank.sql` (it deletes and re-creates everything, also your test accounts).
- **Keep your data:** open phpMyAdmin, click `bloodbank`, open the **SQL** tab, paste `database/upgrade_v1_2.sql`, click **Go**. Run it **once**.

## Who commits what

Every file has one owner, so there are no merge conflicts. **Member 1 goes first** (the others need the new database columns). Then Member 2 and Member 3 in any order, on different days.

| Member | Branch | Commits |
|---|---|---|
| Member 1 (Nazmul Ahmed Fahim) | `feature/blood-banks-database` | 1. Add blood banks, stock and donor rest time to the database<br>2. Add donor rest helpers and automatic Available switch<br>3. Add Blood Banks links to the menus and a better thank-you message<br>4. Document version 1.2 in the README and viva notes |
| Member 2 (Jannatul Mawoa) | `feature/public-blood-banks-and-donor-rest` | 1. Limit gender to Male and Female<br>2. Add public Blood Banks page<br>3. Add donation confirm pop-up and rest time to the donor pages<br>4. Update ER diagram and schema for blood banks |
| Member 3 (Amena Khatun) | `feature/request-form-and-admin-blood-banks` | 1. Make the description required and the medical document optional<br>2. Show the chosen blood bank on the request pages<br>3. Add admin pages to manage blood banks and stock<br>4. Keep the donor rest time correct when the admin edits donors<br>5. Add version 1.2 tests to the checklist |

Each package contains a `STEPS_MemberN.txt` file with the exact commands.

## After everyone merged

1. Everyone: `git checkout main` and `git pull`.
2. Everyone who already has a database: run `database/upgrade_v1_2.sql` once (or import `bloodbank.sql` for a fresh start).
3. Do the new boxes in **J2** of `docs/TEST_CHECKLIST.md`.
4. Create the tag: `git tag v1.2` then `git push origin v1.2`.
