# BloodBank – Blood Donation and Blood Request System

**Live site:** https://bms-l3t1.great-site.net/

BloodBank is a website that helps people **find blood** and **give blood**. A family that needs blood sends a request. An admin checks it. Then donors who match are asked to help. Everyone can also see which blood banks and hospitals have blood in stock.

**Course:** ICE 3324 – Database Management Lab (Database-Driven Application Development)
**Teacher:** Adnan Ibney Faruq
**Version:** v1.2

> BloodBank does **not** decide if a person is medically fit to donate. A doctor must decide that.

---

## 1. Team

| | Member 1 (Team leader) | Member 2 | Member 3 |
|---|---|---|---|
| **Name** | Nazmul Ahmed Fahim | Jannatul Mawoa | Amena Khatun |
| **GitHub** | [@CAPTANIOUS](https://github.com/CAPTANIOUS) | [@disha-0424](https://github.com/disha-0424) | [@tonni-048](https://github.com/tonni-048) |
| **Email** | nazmulahmedfahim16@gmail.com | dishajannat2404@gmail.com | amenakhatuntonni@gmail.com |

### What each member built

**Member 1 – Nazmul Ahmed Fahim: database, security and core**
- Database design and SQL: 13 tables, keys, constraints, indexes, views, triggers, stored procedure, sample data
- Configuration, PDO connection, sessions, role guards, CSRF protection, helper functions
- Registration, login, logout, idle logout, password strength bar
- Request workflow rules (status changes, transactions with `SELECT ... FOR UPDATE`), donor answers
- Secure medical document upload and the protected document viewer
- Public pages: home, about, become a donor, request blood, custom 404 page
- Demo and advanced SQL queries
- Version 1.2 database (blood banks, stock, donor rest time) and putting the site online

**Member 2 – Jannatul Mawoa: donor module**
- Donor dashboard, profile, notifications, matching requests, donation history
- Public **Find Donors** search
- Admin side for donors: donor list, donor details, edit, activate/deactivate, donation records, CSV export
- ER diagram, relational schema, viva notes, presentation outline
- Version 1.2: public **Blood Banks** page, donation confirm pop-up, rest time on donor pages, gender Male/Female

**Member 3 – Amena Khatun: requester module, admin requests and design**
- BloodBank design theme (colours, layout, print rules)
- Requester dashboard, create/edit request, my requests, request details
- Admin dashboard, request list, request review, add a request, reports
- Setup guide and test checklist
- Version 1.2: request form (description required, document optional), blood bank shown on requests, admin pages to manage blood banks and stock

Every member's commits are in the **Commits** and **Pull requests** tabs of this repository. A file-by-file list is in [docs/TEAM_CONTRIBUTION.md](docs/TEAM_CONTRIBUTION.md).

---

## 2. Who uses it

| User | What they can do |
|---|---|
| **Visitor** | Read the home page, search donors by blood group and district, see blood banks and their stock. Phone numbers of donors stay hidden. |
| **Donor** | Keep a profile, switch availability, accept or decline requests, confirm a donation, see notifications and history. |
| **Requester** | Send a blood request (or request from a blood bank), follow it by status, see when a donor accepts. |
| **Admin** | Review, approve or reject requests, ask donors, record donations, manage users and blood banks, read and print reports. |

## 3. Main features

- **Request workflow:** Pending → Under Review → Approved → Donor Matched → Completed (or Rejected / Cancelled). Every change is saved in a history. Only the admin can mark a request Completed.
- **Donor matching** by blood group and district.
- **Blood banks and hospitals:** public page with location, phone and blood groups in stock. A requester can phone the place or press **Request blood online**. The admin keeps the stock up to date.
- **Donor rest time:** after a donation, the donor confirms the date in a pop-up and becomes **Unavailable**. The donor is **Available** again after **90 days (men)** or **120 days (women)**.
- **Request form:** description is required, medical document is optional.
- **Secure documents:** PDF, JPG or PNG only; real file type and size are checked; only the owner and the admin can open a file.
- **Reports** for the admin, which can be printed.
- **Security:** hashed passwords, prepared statements, escaped output, CSRF tokens, role checks, login lock after 5 wrong tries, idle logout, admin activity log.

## 4. Technology

HTML5, CSS3, JavaScript, Bootstrap 5 · Core PHP 8 (PDO) · MySQL / MariaDB · Apache (XAMPP) · VS Code, Git, GitHub. No framework is used.

## 5. Database

Database name: `bloodbank`. **13 tables, 23 foreign keys, 4 views, 2 triggers, 1 stored procedure, 32 indexes.**

| Table | Stores |
|---|---|
| `users` | Everyone who can log in (admin, donor, requester) |
| `donors` | Blood group, district, availability, last donation, rest date |
| `blood_groups`, `districts` | The 8 blood groups and the 64 districts |
| `blood_requests` | Every request and its status |
| `blood_centres`, `blood_stock` | Blood banks and how many bags of each group they have (many-to-many) |
| `medical_documents` | File name of the uploaded document |
| `donor_responses` | Which donor was asked for which request, and the answer (many-to-many) |
| `donations` | Every donation that happened |
| `request_status_history` | Timeline of each request |
| `notifications`, `admin_logs` | Messages and the admin audit trail |

Documents: [ER diagram](docs/ER_DIAGRAM.md) · [Relational schema](docs/RELATIONAL_SCHEMA.md) · [Design notes](docs/DATABASE_DESIGN.md) · [SQL topics map](docs/SQL_REQUIREMENTS_MAP.md)

![ER diagram](docs/er_diagram.png)

Demo queries: `database/queries_demo.sql` (basics, JOIN, GROUP BY, subqueries, view, trigger) and `database/advanced_queries.sql` (ALTER, EXISTS, stored procedure, transactions and more).

## 6. Run it on your computer

1. Install **XAMPP**. Start **Apache** and **MySQL**.
2. Get the code. **The folder must be named `BloodBank`.**
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/CAPTANIOUS/Blood-Bank.git BloodBank
   ```
3. Open `http://localhost/phpmyadmin` → **Import** → choose `database/bloodbank.sql` → **Import**.
4. Open **http://localhost/BloodBank/**

Already have v1.1 data? Do not import again. Run `database/upgrade_v1_2.sql` once in the **SQL** tab instead.

**Test accounts (local only):**

| Role | Email | Password |
|---|---|---|
| Admin | `admin@bloodbank.com` | `Admin@123` |
| Donor | `rahim@example.com` | `Donor@123` |
| Requester | `farhana@example.com` | `Requester@123` |

| Problem | Fix |
|---|---|
| "Cannot connect to the database" | Start **MySQL** in XAMPP and import `bloodbank.sql`. |
| Page not found or no style | The folder must be exactly `BloodBank` inside `htdocs`. |
| Upload fails | Use a PDF, JPG or PNG smaller than 5 MB. |

## 7. Online version

The site runs on a free PHP + MySQL host. Steps used:

1. Create a database on the host and import `database/bloodbank_hosting.sql` (free hosts do not allow triggers or views, so this file has none; PHP does the same work).
2. In the **upload copy only**, set the host's database values in `config/database.php`, `BASE_URL` to `''` and `APP_DEBUG` to `false` in `config/config.php`.
3. Upload all files into `htdocs` so that `index.php` is directly inside it.
4. Change the admin password and remove the test accounts.

The database password is never stored in this repository.

## 8. Folder map

```
BloodBank/
├── config/       settings and database connection
├── includes/     shared code: security, helpers, layout, workflow rules
├── assets/       CSS, JavaScript, Bootstrap
├── donor/        donor pages
├── requester/    requester pages
├── admin/        admin pages
├── database/     bloodbank.sql, bloodbank_hosting.sql, upgrade_v1_2.sql, demo queries
├── docs/         ER diagram, schema, design notes, test checklist, viva notes
├── uploads/      medical documents (private)
└── *.php         public pages
```

## 9. Known limits

- Notifications appear only inside the website (no email or SMS).
- Matching uses the exact blood group, not compatible groups.
- No "forgot password" page.
- The admin checks medical documents by eye.

## 10. More documents

[Test checklist](docs/TEST_CHECKLIST.md) · [Viva notes](docs/VIVA_NOTES.md) · [Presentation outline](docs/PRESENTATION_OUTLINE.md) · [Git and GitHub guide](docs/GITHUB_GUIDE.md) · [v1.2 upgrade notes](docs/UPGRADE_v1_2.md)
