# Architecture

Horus Battle Arena is a plain PHP application: a small MVC layer serves the
pages, a JSON endpoint drives the multiplayer screens, and a set of game engine
classes resolves the fights. Everything lives under `php_test/`.

## Request flow

```
Browser
  │
  ├── GET/POST /php_test/app/...        Apache rewrites to app/index.php (.htaccess)
  │       │
  │       ├── Router            config/routes.php  ('METHOD /path' => [Controller, action])
  │       ├── Controller        app/Controllers/*Controller.php
  │       └── View              views/<section>/<page>.php inside views/layouts/main.php
  │
  └── GET/POST /php_test/app/api?action=...
          │
          └── ApiController     includes api.php, which answers in JSON
```

The base path `/nodeTest2/mood-checker/php_test/app` is hard-coded in
`app/index.php` and passed to the router; `View::url()` and `View::asset()`
build links from it.

### Routes

| Method | Route | Controller | Purpose |
|--------|-------|------------|---------|
| GET/POST | `/` | `HomeController::index` | Main menu (mode choice) |
| GET/POST | `/login`, `/register` | `AuthController` | Authentication |
| POST | `/logout` | `AuthController::logout` | Log out |
| GET | `/account` | `AccountController::index` | Stats, history, teams, leaderboard |
| POST | `/account/team/*` | `AccountController` | Create/delete teams, add/remove heroes |
| GET/POST | `/game/single` | `GameController::singlePlayer` | Solo fight |
| GET | `/game/multiplayer` | `GameController::multiplayer` | 1v1 / 5v5 menu |
| GET/POST | `/game/multiplayer-selection` | `GameController::multiplayerSelection` | 1v1 hero pick + queue |
| GET/POST | `/game/5v5-selection` | `GameController::selection5v5` | 5v5 team pick + queue |
| GET/POST | `/game/multiplayer-combat` | `GameController::multiplayerCombat` | Multiplayer fight screen |
| GET/POST | `/game/simulation` | `GameController::simulation` | Balancing simulator |
| GET/POST | `/api` | `ApiController::handle` | JSON API (see below) |
| GET | `/legal` | `LegalController::index` | Legal notice and credits |
| GET | `/debug` | `DebugController::index` | Redirects to `pages/debug/debug.php` (admins only) |

`pages/` holds the pages from before the MVC migration. The auth and account
pages only redirect to their MVC routes; the admin hero editor and the debug
tools are still served from there.

## Game engine (`core/`)

- `Personnage` is the abstract base for every hero: stats (HP, ATK, DEF capped
  at 50, speed), PP per action, temporary buffs, status effects and blessings.
  The eight subclasses in `core/heroes/` define their actions through
  `getAvailableActions()`.
- `StatusEffect` subclasses in `core/effects/` implement damage-over-time,
  stat changes, paralysis, immunity, delayed explosions and damage links.
- `Blessing` subclasses in `core/blessings/` hook into stat calculation, random
  rolls, incoming damage, effect durations and turn start/end, and can add
  actions of their own.
- `Combat` runs a solo fight. One turn goes through these phases:
  1. blessing `onTurnStart` hooks,
  2. effect damage on the faster fighter, then
  3. on the slower one,
  4. effect stat changes on the faster fighter, then
  5. on the slower one,
  6. action of the faster fighter, then
  7. action of the slower one.

  Each phase records entries in `turnActions`, which the front end replays as
  animations (`public/js/combat-animations.js`).
- `MultiCombat` extends `Combat` for 1v1: both players submit an action and
  `resolveMultiTurn()` resolves them with the same phases. `getStateForUser()`
  builds the JSON state seen by each player.
- `TeamCombat` extends `MultiCombat` for 5v5: two teams of five heroes,
  switches resolved before any other action, forced switch when the active
  hero dies, and the fight ends when a whole team is down.
- `AutoCombat` plays AI against AI for the simulator.
- `Services/HeroManager` and `Models/Hero` read heroes from the database;
  `Services/HeroFactory` turns a database row into a `Personnage`;
  `Services/TeamManager` handles 5v5 teams.

## Multiplayer

### Matchmaking

- **1v1** (`MatchQueue`, table `match_queue`): `join_queue` either pairs the
  player with someone already waiting or adds them to the queue. The client
  polls `poll_queue` every 2 seconds; after 30 seconds without an opponent the
  server creates a match against a bot.
- **5v5** (file `data/queue_5v5.json`): `join_queue_5v5` adds the team to the
  file and the client polls `poll_queue_5v5` every second. Entries older than
  two minutes are dropped. After 30 seconds without an opponent, the client
  calls `force_bot_match_5v5` to fight a random bot team.

A match is stored as `data/matches/<match_id>.json` (players, actions of the
current turn, last poll times, winner) plus `<match_id>.state`, the serialized
combat object. The `.json` file is locked with `flock` while a request updates
the match.

### API (`api.php`)

| Action | Used by | Effect |
|--------|---------|--------|
| `join_queue`, `poll_queue`, `leave_queue` | 1v1 selection | 1v1 matchmaking |
| `join_queue_5v5`, `poll_queue_5v5`, `leave_queue_5v5`, `force_bot_match_5v5` | 5v5 selection | 5v5 matchmaking |
| `poll_status` | combat screen, every 2 s | Current state for this player, AFK detection |
| `submit_move` | combat screen | Records the action; resolves the turn once both players (or the bot) have played; records stats at the end |
| `submit_forced_switch` | combat screen (5v5) | Replaces a dead hero |

Errors come back as `{"status": "error", "message": ...}` and the message is
shown to the player.

### Combat loop

```
client                                  server
──────                                  ──────
poll_status (every 2 s)  ─────────────▶ load match + state, update last_poll,
                                        forfeit the opponent after 60 s without poll
                         ◀───────────── turn, both fighters, logs, actions, waiting_for_me
player clicks an action
submit_move              ─────────────▶ store the action; against a bot, pick its action
                                        both actions in? resolve the turn, save state,
                                        record stats when the fight is over
next poll_status         ◀───────────── new turn and turnActions to animate
```

The client also runs a 60-second action timer per turn; a player who lets it
drop to 5 seconds forfeits.

## Database

`full_install.sql` creates everything: `users`, `heroes`, `combat_stats`,
`match_queue`, `teams`, `team_members` and `team_combat_state`, and inserts
the nine heroes. `data/schema.sql`, `data/schema_teams.sql` and
`data/repair_database.sql` are the older incremental scripts kept for existing
installs.

## Deployment

`.github/workflows/deploy.yml` runs on every push to `main`: it connects to the
server over SSH (`DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_KEY`, `DEPLOY_PATH`
secrets) and runs `git pull origin main` in the deployed working copy.
