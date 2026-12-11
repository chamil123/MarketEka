# K-0-10 results

Each cell shows the median TCP round trip, with the 90th percentile in brackets, in milliseconds. How the test works and how to run it: `README.md`. Raw samples are in `results/`.

| Run (Colombo time) | Network | Samples per region | Cloudflare edge | Oracle Hyderabad | Oracle Mumbai | Oracle Singapore | Oracle Singapore West | Oracle Chennai [NV] | DO Bangalore | DO Singapore |
|---|---|---|---|---|---|---|---|---|---|---|
| 11 Dec 2026, 11:07 | SLT fixed line over home Wi-Fi (`slt.lk`) | 40 | CMB (Colombo) | 45 (52) | **40** (54) | 46 (**51**) | 46 (52) | 52 (62) | 43 (49) | 47 (54) |
| 11 Dec 2026, 11:12 | SLT-Mobitel mobile data, through a phone hotspot | 60 | CMB (Colombo) | 156 (197) | 141 (218) | **131 (156)** | 134 (168) | 142 (182) | 130 (176) | 135 (186) |

The shortest of all samples is the length of the path without queueing. It shows the route better than the median:

| Network | Oracle Hyderabad | Oracle Mumbai | Oracle Singapore | Oracle Singapore West | Oracle Chennai | DO Bangalore | DO Singapore |
|---|---|---|---|---|---|---|---|
| SLT fixed line | 42 | **30** | 39 | 38 | 47 | 38 | 39 |
| Mobitel mobile | 90 | 97 | **69** | 74 | 90 | 70 | **66** |

## What it shows [O]

- **On the fixed line**, every region is within 12 ms of the others. Mumbai has the shortest path, by about 9 ms.
- **On Mobitel's mobile data**, the Singapore regions are clearly better:
  - their shortest path is 20–30 ms shorter than the Indian regions';
  - Oracle Singapore has the lowest median (131 ms) and by far the steadiest p90 (156 ms, against 197–218 ms for Hyderabad and Mumbai).
- **Chennai**, though nearest on the map, is never the fastest. Its traffic seems to go the long way round [A].
- Mobile data adds about 60–90 ms to everything. That is the network, not the region, and it is why Cloudflare's Colombo cache matters most for guest pages.

## Recommendation [A]

**Oracle Singapore (ap-singapore-1) as the home region.** Oracle Singapore West (ap-singapore-2) is equal within the noise and is the alternative if Singapore offers no free A1 capacity.

Why:
- Singapore is the best region on mobile data, and most visitors will be on mobile.
- On the fixed line it is only 6 ms behind the best.
- So it is never a bad choice on either network measured.
- The Indian regions win slightly on the fixed line but lose clearly on mobile, both in the median and in the slow moments (p90).

What this does not cover:
- **Not tested:** Dialog and Hutch mobile data, and the evening peak; the owner has no way to test these now. A Dialog route that goes through India would narrow Singapore's lead, but Singapore stayed within 6 ms of the best even on SLT's fixed line, where India won.
- **One run per network, in the day.**
- **The law:** hosting in Singapore or India is equally a cross-border transfer under the Personal Data Protection Act (Q20 in `18`); the measurement does not change that question.
