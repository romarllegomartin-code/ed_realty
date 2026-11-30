ED REALTY INC. - Website (PHP 8, MySQL/MariaDB, HTML, CSS, JavaScript)
=====================================================================

REQUIREMENT: XAMPP with PHP 8.0 or newer. No Composer, no internet and no extra
PHP extensions need to be installed.

UPDATING FROM THE FIRST VERSION
1. Back up first: sign in, click "Download Database Backup", and copy your whole
   old ed_realty folder to a safe place (outside htdocs).
2. Copy the new files over C:\xampp\htdocs\ed_realty and choose "Replace".
   Do NOT delete the old folder: it holds your uploaded photos and saved PDFs.
   If you edited includes\config.php, copy your settings into the new file.
3. Open the website once. The new tables and column are added automatically.
   Existing inquiries, models and records are kept.
4. Press Ctrl+F5 if the page still looks old.

SETUP (Windows, new installation)
1. Extract the ZIP. Copy the "ed_realty" folder into  C:\xampp\htdocs\
2. Open the XAMPP Control Panel and Start "Apache" and "MySQL".
3. Open  http://localhost/ed_realty/
   The database "ed_realty", its tables, the 8 sample models and the Super Admin
   account are created automatically on this first visit.

   (Optional manual setup: open http://localhost/phpmyadmin > Import >
    choose database/ed_realty.sql > Import.)

If your MySQL root account has a password, or MySQL uses another port,
edit includes/config.php.

PAGES
  Guest website (no sign-in box):  http://localhost/ed_realty/
  Super Admin sign in:             http://localhost/ed_realty/admin.php
      Username: superadminrealty
      Password: superadminrealty2026

To see the guest view while signed in as Super Admin, use a private/incognito window.

SUPER ADMIN GUIDE
- Inquiries ......... Set filters > Generate. Then "Print Report" or "Save Report as PDF".
- Receipt ........... In each row: "Print" or "Save PDF".
- Browser PDF ....... In the Print window you can also choose "Save as PDF" as the printer.
- PROCESS ........... In the Inquiries table, click "PROCESS", check the client,
                      then click "PAYMENT".
- Walk-In ........... Click "PROCESS" on the Super Admin home page, enter the
                      client's details, click "PROCESS", then "PAYMENT".
- Payment ........... Cash: enter an amount equal to or more than the price.
                      Installment: down payment, EIR, 3 to 300 months and the
                      first due date. Click "Save Payment".
- Contract .......... "PRINT CONTRACT" opens the PDF; "Save Contract as PDF"
                      downloads it. Paper: 8.5 x 13 in, portrait, 100% size.
                      If Windows does not list 8.5 x 13, add a custom paper size
                      in the printer settings.
- Mistakes .......... Saved payments are not edited. Void the record with a
                      reason, then enter it again. The next contract gets a new number.
- Saved PDFs ........ Files are stored in the "inquiries pdf" folder.
- Model houses ...... Click "Manage Model Houses", then "Change Photo" or "Edit",
                      then "Save". Use "Cancel" to discard.
                      Photos: JPG, PNG or WEBP, up to 5 MB, stored in "model houses".
                      A 3:2 landscape photo (for example 1200 x 800) looks best.
- Activity Log ...... Sign-ins, inquiries, edits, report and PDF actions.
                      Print entries record that a print page was opened.
- Model History ..... Details before and after every saved change.
- Backup ............ "Download Database Backup" gives a .sql file.
                      Keep it somewhere safe (it contains customer data).
                      Also copy the "model houses" and "inquiries pdf" folders:
                      the .sql file stores file names, not the files themselves.
                      Restore: phpMyAdmin > select ed_realty > Import.

DATABASE TABLES
  users                 Super Admin account (hashed password)
  house_models          Current model details, price and photo file name
  house_model_history   Backup of old and new model versions
  inquiries             Customer inquiries
  inquiries_backup      A second copy of every inquiry, saved at the same moment
  generated_files       Record of every saved PDF
  activity_logs         Audit trail
  sales                 Payment records (cash or installment) and contract numbers
  sales_backup          A copy saved when a payment is created or voided

HOW THE MONTHLY MORTGAGE IS COMPUTED
  The rate you enter is the Effective ANNUAL Interest Rate (EIR).
  Monthly rate i = (1 + EIR) ^ (1/12) - 1
  Monthly payment = Loan x i / (1 - (1 + i) ^ -months)     (0% = Loan / months)
  Interest is on the diminishing balance; the last payment absorbs rounding.
  No fees, penalties, taxes or insurance are included. A lender that quotes a
  nominal rate (monthly rate = annual / 12) will get a different amount.

THE CONTRACT IS A TEMPLATE
  Have a Philippine lawyer review includes/contract.php before using it with
  clients. Fill in the blanks (representative, title number, areas, license to
  sell, turnover date, charges, penalties) before signing. It has no notarial
  acknowledgment page. Confirm your project has a DHSUD License to Sell.

TICKET NUMBERS
  Format 1000-YYYYMMDD: a running number starting at 1000, then the date the
  inquiry was submitted (Philippine time). Example: 1000-20261130, 1001-20261130,
  1002-20261201. The running number does not restart each day.
  (An occasional skipped number is normal if a save fails.)

BEFORE GOING ONLINE (the XAMPP defaults are for local use only)
- Replace the sample phone, e-mail, models, prices and pictures.
  Contact details are in includes/config.php.
- Use HTTPS, set a strong MySQL password (not a blank root), and change the
  Super Admin password. To make a new password hash:
      php -r "echo password_hash('NewPassword', PASSWORD_DEFAULT);"
  then paste it into users.password_hash in phpMyAdmin.
- The .htaccess files block direct access to "includes", "database" and
  "inquiries pdf". Make sure the web server honors them (Apache AllowOverride All,
  which is the XAMPP default). On another web server, block these folders yourself.
- You collect personal information, so publish a privacy notice and check your
  duties under the Philippine Data Privacy Act.
