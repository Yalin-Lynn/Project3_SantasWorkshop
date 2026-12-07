### G1 — Theme Switching Performance Test

| Test Item | Result |
|---|---|
| Test Date | December 6, 2026 |
| Tester | Yalin Zhang |
| Environment | Google Chrome, Windows, CODD deployment |
| Total Trials | 20 |
| Day Theme Trials | 10 |
| Night Theme Trials | 10 |
| Average Style/Layout Time | 1.430 ms |
| Minimum Style/Layout Time | 0.800 ms |
| Maximum Style/Layout Time | 2.200 ms |
| Average Frame Latency | 33.265 ms |
| Minimum Frame Latency | 30.300 ms |
| Maximum Frame Latency | 36.300 ms |
| Original Theme Restoration | Successful |
| Result | Completed successfully |

**Testing Method:** Used the browser Performance API and two consecutive requestAnimationFrame callbacks to measure 20 alternating day and night theme transitions.

**Conclusion:** The theme system demonstrated low style and layout computation overhead and relatively consistent frame latency in the tested environment.

**Limitation:** The test measures client-side theme attribute changes and approximate frame latency. It does not measure database operations, network latency, complete CSS animation duration, or performance across different devices.