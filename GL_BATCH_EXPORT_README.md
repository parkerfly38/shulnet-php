# GL Batches

Hand payments to QuickBooks Online, or other accounting software, in recorded batches. A payment goes in one batch only,
so it can't be entered twice. There is no live connection to QuickBooks: you download a file and import it.

The screen is **System → GL Batches** (`/admin/gl-batch`) and needs the Finance permission. How the code works, and its
rules, are in [app/Services/GLBatches/README.md](app/Services/GLBatches/README.md).

## Setup

1. Run `php artisan migrate`.
2. Optional: `php artisan db:seed --class=ChartOfAccountsSeeder` loads common synagogue accounts, including Checking and
   Undeposited Funds. It resets the names of accounts with the same codes.
3. In **Chart of Accounts**, make sure there is an asset account for the bank. If QuickBooks calls an account something
   else, fill in **Name in QuickBooks**. A sub-account is `Parent:Sub`, for example `Donations:Building Fund`.
4. In **GL Batches → Accounts for batches**, choose the account money is deposited to. Payment methods can have their
   own, for example a Stripe clearing account.
5. Choose an account for income with no GL account, or leave it so batches stop until each line has one.

## Each batch

1. Choose dates and check the preview. For the first batch, start after the last day already in your books.
2. **Make batch**, then download the **QuickBooks file (CSV)**.
3. In QuickBooks Online, turn off account numbers, then import under Settings → Import data → Journal entries. Dates are
   month/day/year.
4. Check the totals, then **Mark as entered**.

If the import fails because of an account name, fix the name in the chart of accounts and download the file again. If the
batch itself is wrong, **Void batch** releases its payments. A batch marked as entered can't be voided.

## The files

- **QuickBooks file**: one journal per day, with one line per account and side. No member or donor names.
- **Details (Excel)**: every debit and credit with the invoice, member, payment method and transaction ID. Use it to
  check a batch, or to import into other software such as Sage.

## Not tested

The CSV follows Intuit's published instructions but has not been imported into a real QuickBooks company. Try one small
batch first.

## Changed from the older export

The export on the Reports page listed only the income side, skipped lines with no account, left out payments made during
the last day, and could be run twice. `/admin/gl-batch/export` and `/admin/gl-batch/summary` are gone.
