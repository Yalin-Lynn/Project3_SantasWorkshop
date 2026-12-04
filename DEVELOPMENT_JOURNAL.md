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