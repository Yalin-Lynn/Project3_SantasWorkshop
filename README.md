# Santa's Workshop – Adaptive Christmas Sliding Puzzle

## 1. Project Overview

Santa's Workshop is a Christmas-themed, adaptive sliding puzzle web application developed for Project 3 of CSC 6370 Web Programming at Georgia State University.

The project combines traditional Fifteen Puzzle mechanics with personalized settings, Christmas-themed rewards, strategic magic resources, branching storytelling, collaborative challenges, and adaptive difficulty prediction.

Players can solve puzzles, collect Christmas gifts, explore interactive stories, compete on leaderboards, collaborate with friends, and review their gameplay performance through an analytics dashboard.

The application integrates frontend development, backend programming, relational database management, security validation, accessibility, and collaborative software development.

## 2. Project Information

| Item | Details |
|---|---|
| Project | Project 3 – Santa's Workshop |
| Course | CSC 6370 Web Programming |
| Semester | Fall 2026 |
| University | Georgia State University |
| Track | Graduate |
| Team Members | Yalin Zhang and Yunxue Wu |
| Deployment Platform | GSU CODD Server |
| Integration Revision | 8c16c81 |

### Project Links

- **Live Website:** https://codd.cs.gsu.edu/~yzhang130/web/Project3_SantasWorkshop/
- **GitHub Repository:** https://github.com/Yalin-Lynn/Project3_SantasWorkshop
- **GitHub Project Board:** https://github.com/users/Yalin-Lynn/projects/2

## 3. Team Members and Contributions

### Yalin Zhang – Team Leader / Scrum Master

Primary responsibilities:

- Project planning and task coordination.
- GitHub repository and project board management.
- User registration, authentication, and profile management.
- Homepage design and responsive website layout.
- G1: Personalized themes and accessibility settings.
- G2: Christmas gift collection, sharing, and comparison.
- G4: Branching Christmas story and persistent story progress.
- Christmas puzzle image assets.
- Team information page.
- Theme-switching performance measurement.
- Final Git integration and CODD deployment.
- Project documentation and submission preparation.

### Yunxue Wu – Product Owner / Game Developer

Primary responsibilities:

- Sliding puzzle mechanics and board generation.
- Server-side gameplay validation.
- Game sessions and persistent gameplay records.
- Leaderboard implementation.
- G3: Strategic magic resources and adaptive audio.
- G5: Friendship and collaborative puzzle challenges.
- G6: Adaptive difficulty prediction and analytics.
- Database schema development and integration.
- Visit-only fallback implementation.
- Cross-feature integration of G1–G6.
- Gameplay and backend integration documentation.

Both team members contributed to project planning, debugging, integration, and collaborative development.

## 4. Core Game Features

### 4.1 Sliding Puzzle Gameplay

The application supports five puzzle board sizes:

- 3 × 3
- 4 × 4
- 6 × 6
- 8 × 8
- 10 × 10

The default board size is 4 × 4.

Players can choose from three Christmas-themed puzzle images:

- Santa Claus
- Snowman
- Christmas Tree

Puzzle boards are generated through legal tile movements to maintain solvability.

### 4.2 Game Controls

The game provides:

- Start new game.
- Reset current game.
- Abandon current game.
- Legal tile movement.
- Movable tile highlighting.
- Move counter.
- Elapsed time tracking.
- Optional tile numbers.
- Reference image.
- Keyboard navigation.
- Victory feedback.
- Game history.

### 4.3 Persistent Game Sessions

Authenticated gameplay sessions are stored in the database.

The server maintains authoritative puzzle state, including:

- Current board configuration.
- Board size.
- Image mode.
- Difficulty level.
- Number of moves.
- Elapsed time.
- Assistance usage.
- Session status.
- State version.

Players can recover eligible unfinished game sessions.

### 4.4 Leaderboard

Completed puzzle sessions generate persistent score records.

The leaderboard supports comparisons based on:

- Board size.
- Difficulty level.
- Assistance usage.
- Number of moves.
- Completion time.

Server-side validation and database constraints help prevent duplicate score records.

## 5. Graduate Features

### G1 – Personalized Themes and Accessibility

**Primary Implementer: Yalin Zhang**

Players can customize their experience through persistent profile preferences.

Implemented features include:

- Day theme.
- Night theme.
- Automatic theme switching based on local time.
- Christmas snowflake animations.
- Reduced-motion settings.
- System reduced-motion preference support.
- Persistent theme preferences.
- Responsive page layouts.

Automatic theme selection uses the player's local time. Day mode is selected between 7:00 AM and 7:00 PM, while night mode is selected outside that period.

Reduced-motion settings take priority over decorative animation effects.

Theme-switching performance was measured during development using repeated browser-side measurements.

Recorded development measurements:

| Metric | Approximate Mean |
|---|---:|
| Style update latency | 1.430 ms |
| Frame latency | 33.265 ms |

These measurements represent the development environment and are not universal performance guarantees.

**Relevant source files:**

- `profile.php`
- `includes/theme.php`
- `js/themes.js`
- `css/style.css`

**Development revision:** `093644e`

### G2 – Christmas Gift Collection and Sharing

**Primary Implementer: Yalin Zhang**

Players can earn Christmas gifts by satisfying predefined gameplay achievement requirements.

| Gift | Achievement Requirement |
|---|---|
| First Christmas Gift | Complete at least one puzzle |
| Winter Explorer | Complete at least three puzzles |
| Speed Master | Complete an unassisted 4 × 4 puzzle within 60 seconds |
| Christmas Champion | Complete at least ten puzzles |
| Legendary Trophy | Complete an unassisted 10 × 10 puzzle |

Gift ownership is stored in the database.

Players can:

- View collected gifts.
- Review locked achievements.
- Share eligible gifts.
- Remove gift sharing.
- Compare shared achievements with other players.

Gift eligibility is evaluated using server-side gameplay records. Database uniqueness constraints prevent duplicate gift ownership records.

**Relevant source files:**

- `rewards.php`
- `api/rewards.php`
- `api/game_rewards.php`
- `js/rewards.js`
- `database/rewards.sql`

**Development revision:** `20b9fa7`

### G3 – Strategic Magic Resources and Adaptive Audio

**Primary Implementer: Yunxue Wu**

The magic resource system introduces strategic decisions during gameplay.

Players earn magic resources by completing puzzles and can spend them on competing assistance options:

- Temporary puzzle hints.
- Temporary full-image previews.

Resource costs and assistance durations vary according to difficulty.

Magic transactions are recorded in a persistent ledger.

The system includes:

- Persistent magic balances.
- Difficulty-dependent assistance costs.
- Balance validation.
- Duplicate transaction protection.
- Assistance usage tracking.
- Transaction-based resource updates.

Adaptive audio provides gameplay feedback and victory effects. Audio playback is controlled by the player rather than automatically starting without interaction.

**Relevant source files:**

- `api/magic.php`
- `api/game_sessions.php`
- `js/magic.js`
- `js/audio.js`
- `js/game.js`
- `database/schema_yunxue.sql`

**Development revision:** `b341e0d`

### G4 – Branching Christmas Story

**Primary Implementer: Yalin Zhang**

The interactive story, The Missing Christmas Star, connects narrative choices with puzzle challenges.

Players can explore different story branches, including:

- A Christmas forest adventure.
- An ice castle adventure.

Story choices determine subsequent chapters and puzzle requirements.

The system supports:

- Multiple narrative paths.
- Puzzle-based chapter progression.
- Persistent story progress.
- Story completion.
- Story restart.
- Resume functionality.
- Server-side choice validation.
- State-version validation.

Puzzle completion is verified through server-side game session records before eligible story progression is unlocked.

**Relevant source files:**

- `story.php`
- `api/story.php`
- `api/game_story.php`
- `api/game_sessions.php`
- `js/story.js`
- `js/game.js`
- `database/story.sql`

**Development revision:** `673f128`

### G5 – Friendship and Collaborative Puzzle Challenges

**Primary Implementer: Yunxue Wu**

The social system allows authenticated players to establish friendships and participate in collaborative puzzle challenges.

Implemented features include:

- Player search.
- Friend requests.
- Friend request acceptance and rejection.
- Collaborative challenge creation.
- Challenge invitations.
- Invitation acceptance and rejection.
- Shared puzzle boards.
- Player contribution tracking.
- Cooperative puzzle completion.
- Periodic state synchronization.

The server maintains authoritative challenge state.

State-version validation and database transactions help prevent conflicting moves and stale updates.

Challenge participation is restricted to authorized users.

**Relevant source files:**

- `friends.php`
- `challenge.php`
- `api/friends.php`
- `api/challenges.php`
- `js/friends.js`
- `js/challenge.js`
- `css/social.css`
- `database/schema_yunxue.sql`

**Development revision:** `888067c`

### G6 – Adaptive Difficulty Prediction and Analytics

**Primary Implementer: Yunxue Wu**

The application uses a rule-based adaptive difficulty model named `recent_3_rule_v1`.

The model evaluates up to three recent completed puzzle sessions using:

- Average number of moves.
- Average completion time.

The predicted difficulty is classified as Easy, Normal, or Hard.

#### Prediction Rules

| Condition | Predicted Difficulty |
|---|---|
| No completed gameplay history | Normal |
| Average moves below 60 and average time below 120 seconds | Hard |
| Average moves above 120 or average time above 300 seconds | Easy |
| All other conditions | Normal |

When fewer than three completed sessions are available, the model uses the available completed history.

Abandoned and unfinished sessions are excluded from completed-history calculations.

#### Analytics Dashboard

The analytics dashboard presents:

- Total game sessions.
- Completed sessions.
- Abandoned sessions.
- Active sessions.
- Average moves.
- Average completion time.
- Assistance usage.
- Difficulty predictions.
- Gameplay performance trends.
- Prediction history.
- Baseline comparison.
- Prediction accuracy.
- Error rate.
- Mean absolute error.

The fixed Normal difficulty is used as a baseline.

Evaluation compares stored predictions against a rule-derived target based on subsequent completed gameplay outcomes. Difficulty levels are encoded as Easy = 0, Normal = 1, and Hard = 2 for ordinal mean absolute error calculations.

Unavailable evaluation metrics are displayed as N/A when eligible completed evaluation records are insufficient.

This model is a lightweight rule-based prediction system rather than a trained machine learning model. Its evaluation target is a gameplay-derived proxy and should not be interpreted as independent ground truth.

**Relevant source files:**

- `analytics.php`
- `api/adaptive.php`
- `api/analytics.php`
- `api/game_sessions.php`
- `js/analytics.js`
- `css/analytics.css`

**Development revision:** `11faeaa`

## 6. Visit-Only Fallback

The application provides a visit-only gameplay option when authenticated database-backed gameplay is unavailable.

The fallback supports:

- Local puzzle generation.
- Tile movement.
- Multiple board sizes.
- Christmas image selection.
- Move counting.
- Timing.
- Temporary gameplay statistics.
- Theme and reduced-motion controls.

Visit-only gameplay does not require persistent game session records.

The following features are unavailable in visit-only mode:

- Persistent scores.
- Global leaderboard updates.
- Magic resources.
- Persistent achievements.
- Story progression.
- Collaborative challenges.
- Adaptive prediction based on stored history.

Visit-only gameplay is not a fully offline Progressive Web Application. Initial access to the fallback page and its resources may still require a network connection.

**Relevant source files:**

- `offline.php`
- `js/offline.js`
- `css/offline.css`
- `db.php`

**Development revision:** `2ab3a07`

## 7. Technology Stack

| Layer | Technology |
|---|---|
| Frontend Structure | HTML5 |
| Styling | CSS3 |
| Client-Side Programming | JavaScript |
| Asynchronous Communication | Fetch API and JSON |
| Backend Programming | PHP |
| Database | MySQL / MariaDB |
| Database Access | MySQLi Prepared Statements |
| Authentication | PHP Sessions |
| Version Control | Git |
| Collaboration | GitHub and GitHub Projects |
| Deployment | GSU CODD Server |
| Development Tools | Visual Studio Code, FileZilla, SSH |

## 8. Application Architecture

The application follows a multi-layer web architecture.

**Presentation Layer**

HTML, CSS, and JavaScript provide the user interface, puzzle interaction, accessibility controls, and visual feedback.

**Application Layer**

PHP pages and API endpoints manage authentication, gameplay validation, reward eligibility, story progression, social interactions, and analytics.

**Data Layer**

MariaDB stores user accounts, preferences, game sessions, scores, achievements, story progress, magic transactions, friendships, challenges, and analytics events.

### Request and Response Flow

1. The player performs an action in the browser.
2. JavaScript sends an asynchronous request to a PHP API endpoint.
3. The server validates authentication, authorization, request parameters, and relevant state versions.
4. The backend reads or updates the database.
5. The server returns a JSON response.
6. JavaScript updates the interface using the returned authoritative state.

The database-backed gameplay system does not rely exclusively on client-side validation.

## 9. Project Directory Structure

| Path | Purpose |
|---|---|
| `index.php` | Homepage |
| `login.php` | User login |
| `register.php` | User registration |
| `logout.php` | Session logout |
| `profile.php` | User profile and preferences |
| `game.php` | Main puzzle gameplay |
| `leaderboard.php` | Player rankings |
| `rewards.php` | Christmas gift collection |
| `story.php` | Interactive Christmas story |
| `friends.php` | Friendship management |
| `challenge.php` | Collaborative challenges |
| `analytics.php` | Gameplay analytics |
| `offline.php` | Visit-only fallback |
| `team.html` | Team information |
| `db.php` | Database connection configuration |
| `api/` | PHP API endpoints |
| `css/` | Stylesheets |
| `js/` | JavaScript modules |
| `images/` | Christmas puzzle image assets |
| `includes/` | Shared navigation and theme components |
| `database/` | SQL schema and installation scripts |
| `evidence/` | Development and testing evidence |
| `README.md` | Project documentation |
| `DEVELOPMENT_JOURNAL.md` | Development history |
| `TEST_CASES.md` | Test documentation |

## 10. Database Design

The application uses 17 project-specific relational database tables.

| Table | Purpose |
|---|---|
| `p3_users` | User accounts and authentication |
| `p3_profiles` | User profile information |
| `p3_preferences` | Persistent user preferences |
| `game_sessions` | Puzzle session state and history |
| `scores` | Completed puzzle scores |
| `magic_balances` | Player magic resource balances |
| `magic_ledger` | Magic resource transaction history |
| `p3_gifts` | Gift definitions |
| `p3_user_gifts` | User gift ownership |
| `p3_gift_shares` | Shared gift records |
| `p3_story_chapters` | Story chapter definitions |
| `p3_story_choices` | Available narrative choices |
| `p3_story_progress` | Persistent player story progress |
| `friendships` | Friendship relationships |
| `challenges` | Collaborative puzzle challenges |
| `challenge_participants` | Challenge participants and contributions |
| `analytics_events` | Adaptive prediction and analytics events |

### Database Integrity

The database design uses:

- Primary keys.
- Foreign keys.
- Unique constraints.
- Appropriate indexes.
- InnoDB storage engine.
- UTF-8 character encoding.
- Prepared SQL statements.
- Transactions for related state changes.
- State-version fields for concurrency control.

The SQL schema was developed using SQL scripts and the MariaDB command-line interface.

## 11. Installation and Deployment

### 11.1 Requirements

- PHP-enabled web server.
- MySQL or MariaDB database.
- PHP MySQLi extension.
- Database account with appropriate permissions.
- Modern web browser.

### 11.2 Obtain the Source Code

Clone the GitHub repository:

```bash
git clone https://github.com/Yalin-Lynn/Project3_SantasWorkshop.git
cd Project3_SantasWorkshop
```

Use the `main` branch for the integrated application.

### 11.3 Configure Database Credentials

Database credentials must be stored outside the public web directory.

For the CODD environment, the application uses a private `db_credentials.php` file in the user's home directory.

The configuration defines:

```php
<?php
$host = 'localhost';
$user = 'YOUR_DATABASE_USERNAME';
$pass = 'YOUR_DATABASE_PASSWORD';
$db = 'YOUR_DATABASE_NAME';
```

Actual credentials must not be committed to GitHub or placed in publicly accessible directories.

The current database connection implementation is designed for the CODD directory structure. Other hosting environments may require changes to the configuration path.

### 11.4 Fresh Database Installation

For a new database, open the MariaDB command-line interface from the project root and select the assigned database.

```sql
USE your_database_name;
SOURCE database/install.sql;
```

The installation script loads the following schema files:

- `database/schema.sql`
- `database/schema_yunxue.sql`
- `database/rewards.sql`
- `database/story.sql`

The historical upgrade scripts should not be executed again after a fresh installation using the integrated schema.

### 11.5 Existing Database Installation

For an existing deployment:

1. Back up the database.
2. Inspect the existing tables and column definitions.
3. Apply only the required schema additions.
4. Preserve existing users and application records.
5. Avoid destructive database resets.

During the final Yalin CODD deployment, nine existing project tables were preserved and eight additional project tables were successfully created.

### 11.6 Launch the Application

Upload the application files to the appropriate web directory and open the deployed website.

The current team deployment is available at:

https://codd.cs.gsu.edu/~yzhang130/web/Project3_SantasWorkshop/

## 12. Security and Validation

The application implements multiple security and data validation mechanisms.

### Authentication and Authorization

- Password hashing.
- Password verification.
- PHP session-based authentication.
- Authentication checks on protected pages.
- User ownership validation.
- Challenge membership validation.
- Server-side reward eligibility checks.

### Request Validation

- CSRF token validation for protected state-changing requests.
- HTTP method validation.
- JSON request validation.
- Data type and range validation.
- Allowed-value validation.
- Puzzle movement validation.
- State-version validation.

### Database Protection

- Prepared SQL statements.
- Database transactions.
- Duplicate record prevention.
- Unique constraints.
- Private database credentials.
- Controlled database error responses.

### Concurrency and Recovery

Version checks and transactional updates are used to reduce inconsistent state changes during gameplay and collaborative challenges.

Duplicate requests, stale updates, and invalid actions are rejected where supported by the corresponding API.

These mechanisms improve application integrity but do not constitute a comprehensive security audit.

## 13. Accessibility and Responsive Design

Accessibility considerations include:

- Keyboard-operable puzzle controls.
- Visible keyboard focus.
- ARIA labels.
- Current-page navigation indicators.
- Status announcements.
- Reduced-motion support.
- User-controlled audio.
- Responsive page layouts.
- Optional puzzle tile numbers.
- Visual feedback for legal movements.

The application is designed to support different screen sizes and player preferences.

Formal accessibility certification has not been performed.

## 14. Testing and Evidence

Development testing was conducted throughout the implementation process.

Testing focused on functional behavior, database persistence, input validation, and integration between frontend and backend components.

| Feature | Testing Focus | Evidence or Source |
|---|---|---|
| Core Gameplay | Legal moves, puzzle state, completion, session recovery | Game session implementation and development records |
| G1 | Theme persistence, reduced motion, performance | `evidence/G1_Theme_Performance.png` |
| G2 | Gift eligibility, sharing, ownership, duplicate prevention | Reward API and development records |
| G3 | Magic balance, assistance costs, insufficient resources, duplicate protection | Magic API and development records |
| G4 | Story choices, puzzle progression, persistent progress | Story API and development records |
| G5 | Friendship, collaborative moves, stale-state rejection, contribution tracking | Challenge API and development records |
| G6 | Cold start, prediction rules, history filtering, evaluation methodology | Adaptive and analytics modules |
| Fallback | Local gameplay without persistent database-backed records | Visit-only implementation |
| Final Deployment | Database creation, website access, login, gameplay page access | Final deployment confirmation |

Additional documentation:

- `TEST_CASES.md`
- `DEVELOPMENT_JOURNAL.md`
- Git commit history.
- GitHub pull requests.
- Available development screenshots.

The final CODD deployment was confirmed by the team through basic website access, login, and gameplay page access.

A complete post-integration regression test was not performed. Development-stage testing should not be interpreted as verification of every feature in the final integrated deployment.

## 15. Development Process and Collaboration

The project followed a collaborative, incremental development workflow.

### Git Branches

| Branch | Purpose |
|---|---|
| `main` | Integrated project version |
| `yalin-development` | Yalin's development work |
| `yunxue-development` | Yunxue's development work |
| `final-integration` | Final integration branch |
| `backup-yalin-before-merge` | Pre-integration backup |
| `backup-yunxue-before-merge` | Pre-integration backup |

### Development Stages

| Sprint | Period | Focus |
|---|---|---|
| Sprint 1 | November 16–23 | Planning, scope, and initial design |
| Sprint 2 | November 24–30 | Core application and vertical slice |
| Sprint 3 | December 1–7 | Graduate features and integration |
| Sprint 4 | December 8–14 | Documentation, final preparation, and presentation |

The team used GitHub Projects to organize development tasks, track responsibilities, and coordinate implementation.

### Important Git Revisions

| Commit | Description |
|---|---|
| `5041149` | Secure database connection |
| `a0ad49c` | Server-side gameplay and leaderboard |
| `20b9fa7` | G2 Christmas gift collection and sharing |
| `673f128` | G4 branching Christmas story |
| `093644e` | G1 theme-switching performance benchmark |
| `b341e0d` | G3 magic resources and adaptive audio |
| `888067c` | G5 friendship and collaborative challenges |
| `11faeaa` | G6 adaptive prediction and analytics |
| `2ab3a07` | Visit-only fallback |
| `363c3ad` | Cross-feature integration and database installation |
| `084f0b4` | Merge of both development branches |
| `8c16c81` | Final integration merged into main |

The final integration retained both developers' Git histories, combined their development journals, and preserved existing testing documentation.

Yunxue's integrated functional implementation was selected as the primary application version during conflict resolution.

## 16. Known Limitations and Future Improvements

The current application has several limitations.

- The adaptive difficulty model uses a small recent-history window and fixed rules.
- Prediction evaluation depends on the availability of completed gameplay records.
- Prediction targets are derived from gameplay rules rather than independently labeled difficulty outcomes.
- Gameplay performance may be influenced by board size, assistance usage, and player experience.
- Collaborative challenge synchronization uses periodic polling rather than WebSocket communication.
- Visit-only gameplay does not synchronize temporary results with authenticated accounts.
- The database configuration is designed for the CODD hosting environment.
- Some integrated pages retain duplicate navigation markup.
- The story page contains a known navigation opening-tag typo.
- A complete final regression test and formal accessibility audit have not been performed.

Future improvements may include:

- Larger gameplay datasets.
- More advanced adaptive difficulty models.
- Improved prediction evaluation.
- WebSocket-based collaborative synchronization.
- Navigation markup cleanup.
- Automated regression testing.
- Enhanced accessibility verification.
- More Christmas stories, achievements, and puzzle images.

## 17. AI Usage and Asset Credits

AI-assisted development tools, including ChatGPT, were used during the project for activities such as:

- Code refinement.
- Debugging support.
- Documentation preparation.
- Christmas-themed image generation.


## 18. Presentation and Q&A

The final presentation will include a demonstration of the integrated application, explanations of implementation decisions, and discussion of individual contributions.


### Question and Answer Index

| Question | Topic | Speaker | Video Timestamp |
|---|---|---|---|
| Q1 | Gameplay invariants and algorithmic cost | TBD | TBD |
| Q2 | Asynchronous requests and race conditions | TBD | TBD |
| Q3 | Database design and transactions | TBD | TBD |
| Q4 | Authentication and security | TBD | TBD |
| Q5 | Accessibility | TBD | TBD |
| Q6 | Responsive design and performance | TBD | TBD |
| Q7 | Project planning | TBD | TBD |
| Q8 | Git integration and rollback | TBD | TBD |
| Q9 | Team coordination | TBD | TBD |
| Q10 | Architectural trade-offs | TBD | TBD |
| Q11 | Reproducibility | TBD | TBD |
| Q12-D1 | Cross-layer feature trace | TBD | TBD |
| Q12-D2 | Debugging and root cause analysis | TBD | TBD |
| Q12-D3 | Measured engineering trade-off | TBD | TBD |
| Q12-D4 | Concurrency and data integrity | TBD | TBD |
| Q12-D5 | Refactoring and future improvements | TBD | TBD |

The final speaker assignments, source references, evidence references, and timestamps will be added after presentation preparation and recording.

## 19. Acknowledgments

This project was developed as part of CSC 6370 Web Programming at Georgia State University.

The team appreciates the course instruction, technical resources, and CODD hosting environment provided throughout the semester.

---

**Santa's Workshop**

Developed by Yalin Zhang and Yunxue Wu.

Georgia State University | CSC 6370 Web Programming | Fall 2026