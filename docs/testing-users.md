# Symbolon — Testing Users (Local Dev Only)

> **LOCAL & TESTING ONLY:** These are synthetic accounts with lightweight passwords for local POC testing. `TestingUsersSeeder` refuses to run outside `local` / `testing` environments — never use these credentials in staging or production.

## Seeded Test Accounts

| # | Display Name | Email | Password | Role / Status | Birth Date | Coarse Region | Interests | Suggested Test Role |
| :---: | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | **Ana** | `ana.porto@symbolon.test` | `symbolon1` | `member` / `active` | `1988-05-14` | Porto region (`PT-PORTO`) | Art, Nature, Architecture, Photography | Issuer (Round 1) |
| 2 | **Pedro** | `pedro.porto@symbolon.test` | `symbolon2` | `member` / `active` | `1981-09-22` | Porto region (`PT-PORTO`) | Cinema, Music, Travel, Coffee | Seeker #1 / Reciprocal Partner |
| 3 | **Clara** | `clara.braga@symbolon.test` | `symbolon3` | `member` / `active` | `1997-03-08` | Braga region (`PT-BRAGA`) | Ceramics, Books, Hiking, Design | Seeker #2 / Competing Claimant & BOLA Test |

## Profile Bios

- **Ana:** Drawn to quiet alleys, analog film, and small handmade objects with a story.
- **Pedro:** Independent cinema, vinyl records, and slow walks along the river.
- **Clara:** Ceramics hobbyist and independent bookstore wanderer exploring northern trails.

## Re-Seeding or Adding More Users

The seeder is idempotent (safe to re-run without duplicating users or touching your admin account). To add more test users later:
1. Add the entry to `apps/api/database/seeders/TestingUsersSeeder.php` and update the table above.
2. Run from `apps/api`:

```powershell
cd apps/api
php artisan db:seed --class=TestingUsersSeeder
```
