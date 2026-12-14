# Horus Battle Arena

Turn-based fighting game in object-oriented PHP and vanilla JavaScript: solo
fights against an AI, real-time 1v1 and 5v5 multiplayer, and a balancing
simulator. The interface is in French.

Each turn, both fighters pick an action and the faster one acts first. In solo
mode the opponent's action is chosen by a simple AI.

## Features

- **Solo**: pick a champion and an optional blessing, then fight an AI opponent.
- **Multiplayer 1v1**: matchmaking queue with a 30-second countdown; a bot steps
  in if nobody else joins. An opponent who stops polling for 60 seconds forfeits.
- **Multiplayer 5v5**: build teams of five heroes from the account page, switch
  heroes during the fight (a switch is forced when the active hero dies).
- **8 hero classes, 9 heroes, 8 blessings**: each hero has its own actions with
  limited uses (PP); blessings add passives and extra actions.
- **Status effects**: burn, curse, paralysis, delayed bomb, stat swaps, boosts,
  immunity, shared-damage link.
- **Account page**: 1v1 and 5v5 statistics, per-hero win rates, match history,
  streaks, leaderboard and team management.
- **Simulator**: plays every matchup N times, with or without blessings, and
  reports win rates to help balance the heroes.
- **Admin tools** (users with `is_admin = 1`): hero editor and a debug page to
  reset sessions, clear running matches and empty the queue.

## Stack

- PHP 8.2, no framework and no Composer: a small MVC layer (`Router`,
  `Controller`, `View`) on top of the game engine classes in `php_test/core/`.
- MySQL / MariaDB through PDO (users, heroes, stats, 1v1 queue, teams).
- Vanilla JavaScript polling a JSON API (`php_test/api.php`) every 1 to 2 seconds.
- Match state stored as files in `php_test/data/matches/` (`.json` metadata and
  a serialized combat object in `.state`); the 5v5 queue lives in
  `php_test/data/queue_5v5.json`.
- Deployment with GitHub Actions: every push to `main` connects over SSH and
  runs `git pull` on the server (`.github/workflows/deploy.yml`).

See [ARCHITECTURE.md](ARCHITECTURE.md) for the request flow, the API and the
turn resolution.

## Run locally

Requirements: PHP 8.2+ with `pdo_mysql`, Apache with `mod_rewrite` and
`AllowOverride All`, MySQL 8 or MariaDB (XAMPP works).

The application expects to be served under `/nodeTest2/mood-checker/`: this
base path is hard-coded in `php_test/app/index.php`, `php_test/index.php` and a
few legacy pages. Clone the repository to that path under the web root, for
example with XAMPP:

```bash
git clone https://github.com/JomeiYouma/battle-arena.git C:/xampp/htdocs/nodeTest2/mood-checker
```

Create the database (`horus_arena`, 7 tables, 9 heroes):

```bash
mysql -u root --default-character-set=utf8mb4 < php_test/full_install.sql
```

Connection settings are in `php_test/core/Database.php` (`root` with an empty
password, the XAMPP default). The web server must be able to write to
`php_test/data/` and `php_test/data/matches/`.

Then open <http://localhost/nodeTest2/mood-checker/php_test/app/>.

To give an account access to the admin and debug pages:

```sql
UPDATE users SET is_admin = 1 WHERE username = 'your-name';
```

## Project structure

```
php_test/
├── app/            # Front controller (index.php + .htaccess) and controllers
├── config/         # Route table
├── core/           # Game engine (Personnage, Combat, MultiCombat, TeamCombat,
│                   # heroes/, effects/, blessings/) and MVC base classes
├── views/          # Templates rendered by the controllers
├── components/     # Shared PHP components (hero/blessing selection, team manager)
├── public/         # CSS, JS and images
├── data/           # SQL scripts and runtime files (queue, matches)
├── pages/          # Legacy pages: admin and debug tools, redirects to the MVC routes
├── api.php         # JSON API used by the multiplayer screens
└── full_install.sql
```

## Known issues

- On MySQL 8 with the default `ONLY_FULL_GROUP_BY` SQL mode, the account page
  fails in `User::getRecent5v5Matches()`. MariaDB (or MySQL without that mode)
  works.
- `/game/5v5-setup` redirects to `pages/game/multiplayer_5v5_setup.php`, which
  no longer exists.

## Context

Personal student project, non-commercial. Hosted on O2Switch.
