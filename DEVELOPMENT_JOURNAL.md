### December 1, 2026 — Database Setup

**Member: Yalin Zhang**

Today, I successfully connected to the CODD MariaDB database and created three project tables: p3_users, p3_profiles, and p3_preferences. Initially, I encountered an error because I executed SQL commands in the Bash terminal instead of MariaDB. After logging into MariaDB, I resolved the issue and successfully verified the table creation and user table structure. The next step is to configure the PHP database connection and implement user registration and login.

### December 4, 2026 — Database Connection and User Authentication

**Member: Yalin Zhang**

I successfully established the PHP connection to the CODD MySQL database and implemented user registration, login, logout, and session management. User registration automatically creates account information, personal profiles, and default game preferences. During testing, I encountered a missing login page issue, which was resolved by implementing and uploading the required PHP files. All authentication tests passed, including password validation, duplicate registration prevention, session persistence, and access control. The next step is to implement user profile management and personalized game preferences.

### December 5, 2026 — User Profile and Game Preferences

**Member: Yalin Zhang**

I implemented the user profile and game preference management features, allowing users to update their display names, biographies, themes, image modes, board sizes, and accessibility settings. The profile and preferences are stored in MySQL and remain available after refreshing the page or logging in again. I also updated the homepage navigation to provide access to the profile page. The next step is to develop the Christmas-themed website layout and responsive CSS styling.

### December 6, 2026 — Website Design and Responsive Layout

**Member: Yalin Zhang**

I designed and implemented a Christmas-themed website with consistent styling across the login, registration, profile, and homepage interfaces. The homepage displays personalized user preferences retrieved from MySQL and provides navigation to six major project features. I implemented responsive layouts, keyboard focus indicators, day and night theme styles, and reduced-motion support. The next step is to implement advanced theme customization and automatic theme switching.

### December 6, 2026 — G1 Advanced Theme Implementation

**Member: Yalin Zhang**

I implemented the advanced theme system, including manual day and night themes, automatic theme switching based on local device time, decorative snowfall animations, and reduced-motion accessibility settings. I created a shared PHP theme helper and a JavaScript theme controller to maintain consistent visual settings across the homepage and profile page. User preferences are stored in MySQL, and automatic theme settings take priority over manual selections, while reduced-motion preferences override decorative animations. I successfully tested the theme switching and snowfall functionality. The next step is to implement the Christmas gift and achievement reward system.

### December 6, 2026 — G2 Comprehensive Gifts Implementation

**Member: Yalin Zhang**

I implemented the Christmas gift collection system, including three relational database tables, five achievement-based gift definitions, PHP REST-style API endpoints, and a responsive gift collection interface. The system supports gift filtering, collection progress tracking, public sharing, unsharing, and cross-account comparison while protecting private gift collections. I used temporary test records to verify database persistence, duplicate sharing prevention, invalid request rejection, and gift ownership validation. All independent gift functionality and security tests passed. The next step is to implement the branching Christmas story system and later integrate automatic gift unlocking with actual puzzle completion records.

### December 6, 2026 — G4 Branching Christmas Story Implementation

**Member: Yalin Zhang**

I implemented the branching Christmas story system, including three relational database tables, five story chapters, four branching choices, PHP API endpoints, JavaScript interactions, and responsive CSS styling. Players can choose between the Enchanted Forest and the Frozen Castle, which provide different narratives, puzzle sizes, image modes, and story endings. During database initialization, I encountered an issue with inserting story records and resolved it by using plain-text icon values and displaying decorative icons through JavaScript. The system saves player choices and story progress in MySQL and supports resuming and restarting adventures. I successfully tested branch selection, progress persistence, unavailable choice rejection, CSRF protection, and stale request prevention. The next step is to integrate story progression with actual puzzle completion records and conduct final system integration testing.
### December 6, 2026 — G1 Theme Performance Testing

**Member: Yalin Zhang**

I conducted a quantitative performance evaluation of the advanced theme system using the browser Performance API and requestAnimationFrame. I performed 20 alternating day and night theme transitions and recorded an average style and layout computation time of 1.430 milliseconds, an average frame latency of 33.265 milliseconds, and a maximum frame latency of 36.300 milliseconds. The results demonstrated low computation overhead and relatively stable frame latency in the tested browser environment. The original theme was successfully restored after testing without modifying the stored user preferences. I documented the measured results and testing limitations for the final project evaluation and presentation.

### December 6, 2026 — Team Page and Navigation

**Member: Yalin Zhang**

I created a responsive team introduction page that presents the project overview, team members, individual responsibilities, graduate feature assignments, technology stack, and collaboration approach. I integrated the team page into the main website navigation and applied consistent Christmas-themed styling. The page also provides links to the GitHub repository and the main application. This implementation improves website navigation and clearly communicates the division of responsibilities between team members.

### December 4, 2026 — Database Architecture and Secure Connection

**Member: Yunxue Wu**

I designed and implemented the relational database structure for the puzzle game, game sessions, scores, magic resources, friendships, collaborative challenges, and analytics events. I established a secure PHP database connection using an external credentials file and implemented prepared statements, foreign key constraints, indexes, and transaction-based operations. During development, I encountered database connection and file permission issues on the CODD server. I resolved these issues by correcting configuration paths and file access permissions while keeping database credentials outside the public website directory and GitHub repository.


### December 5–7, 2026 — Core Puzzle Game Implementation

**Member: Yunxue Wu**

I implemented the core sliding puzzle game using JavaScript, PHP, and MySQL. The game supports five board sizes (3×3, 4×4, 6×6, 8×8, and 10×10), three Christmas-themed images, legal tile movements, solvable puzzle generation, move counting, elapsed time tracking, game resetting, and completion detection. I implemented server-side game state management to prevent invalid movements and unauthorized score submissions. The game also supports keyboard navigation, movable tile highlighting, responsive layouts, and restoration of active game sessions.


### December 5–7, 2026 — Game History and Leaderboard

**Member: Yunxue Wu**

I implemented persistent game history and a leaderboard system using PHP APIs and MySQL. Completed games are recorded with their board size, difficulty level, number of moves, elapsed time, and assistance status. The leaderboard supports filtering by board size, difficulty, and assistance usage. I implemented deterministic ranking rules and database constraints to prevent duplicate score records. Players can review their previous games and compare their performance with other players.


### December 5–7, 2026 — G3 Strategic Magic Resources and Adaptive Audio

**Member: Yunxue Wu**

I implemented a strategic magic resource system that allows players to earn magic points through puzzle completion and spend them on temporary hints and image previews. Different difficulty levels provide different resource costs and assistance durations. I created database tables for magic balances and transaction history and implemented server-side validation to prevent insufficient-balance spending, duplicate transactions, and unauthorized resource usage.

I also implemented adaptive audio functionality, including user-controlled music, interactive sound effects, and victory feedback. During development, I used controlled game states to verify reward distribution, resource consumption, insufficient-balance rejection, and duplicate completion protection. Assisted games are recorded separately to maintain fair leaderboard comparisons.


### December 5–7, 2026 — G5 Friendship and Collaborative Challenges

**Member: Yunxue Wu**

I implemented a friendship system that allows registered players to search for other users, send friendship requests, and accept or decline invitations. I also developed collaborative puzzle challenges in which two friends can participate in a shared puzzle session.

The collaborative game uses server-authoritative board states, version numbers, transaction-based updates, and periodic synchronization to maintain consistency between participants. I implemented participant authorization, invitation management, contribution tracking, legal move validation, and challenge completion detection.

During development, I examined stale requests, duplicate actions, unauthorized access, and near-simultaneous move submissions. Version-based validation was used to reject outdated requests and prevent conflicting updates from overwriting the shared puzzle state.


### December 7, 2026 — G6 Adaptive Difficulty Prediction

**Member: Yunxue Wu**

I implemented an adaptive difficulty prediction system using a rule-based model named recent_3_rule_v1. The model analyzes the player's three most recent completed puzzle sessions, including average move counts and completion times, to recommend an easy, normal, or hard difficulty level.

For players without sufficient game history, the system uses a normal-difficulty cold-start strategy. Abandoned and incomplete games are excluded from the prediction history. Prediction results and their supporting historical information are stored in the analytics event table to support reproducibility and subsequent evaluation.


### December 7, 2026 — G6 Analytics Dashboard and Model Evaluation

**Member: Yunxue Wu**

I developed an analytics dashboard that presents game history, completion statistics, performance trends, adaptive difficulty predictions, and model evaluation results. The dashboard compares the adaptive prediction model with a fixed normal-difficulty baseline using accuracy, error rate, and mean absolute error.

I implemented data validation to exclude abandoned games, incomplete sessions, invalid prediction records, and duplicate evaluation events. I also documented important limitations, including small sample sizes, differences in puzzle configurations, assistance usage, and the use of rule-based performance categories as evaluation targets.

The dashboard supports a cold-start state and displays unavailable evaluation metrics when insufficient completed-game data is available.


### December 7, 2026 — Visit-Only Fallback and Error Handling

**Member: Yunxue Wu**

I implemented a visit-only fallback mode to improve application reliability when the database or online game API becomes unavailable. The fallback mode allows visitors to play a temporary client-side puzzle without requiring database access.

The fallback game supports multiple board sizes, Christmas images, legal puzzle movements, move counting, elapsed time tracking, keyboard interaction, and local accessibility settings. Temporary game results are not submitted to the online leaderboard or synchronized with persistent user accounts.

I also implemented error handling and recovery messages for network failures, invalid requests, unavailable database services, and uncertain game states. This approach allows users to continue playing locally while protecting the integrity of persistent game records.


### December 7, 2026 — G1–G6 Cross-Feature Integration

**Member: Yunxue Wu**

I integrated Yalin's advanced theme system, Christmas gift collection, and branching story features with the core puzzle game, magic resource system, collaborative challenges, and adaptive analytics features.

I implemented automatic achievement unlocking based on completed puzzle records and connected story progression to server-validated puzzle completion. Gift rewards and story updates are processed together with the authoritative game completion transaction to reduce the risk of inconsistent database states.

I also integrated shared navigation, improved database path compatibility between both team members' CODD environments, and updated the theme controller to support different stored preference formats. These changes establish a unified application structure for all six graduate-level features.


### December 7, 2026 — Database Installation and Deployment Preparation

**Member: Yunxue Wu**

I reviewed and consolidated the database installation scripts to support reproducible deployment. I corrected schema definitions, integrated required database upgrades, and created a centralized installation script that initializes the account, gameplay, reward, story, social, and analytics tables in the appropriate order.

I retained the original database upgrade scripts for development history and documented their relationship to the consolidated installation process. I committed the integrated application to the yunxue-development branch and prepared the project for final integration with Yalin's development branch.

Final deployment and integrated system verification remain part of the team's final project preparation.