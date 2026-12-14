---
name: "UP Van Booking"
description: "Official University of Phayao van booking design system featuring regal purple, crisp white surfaces, warm gold accents, and high-legibility Thai typography."
---

## Overview

UP Van Booking is the official university van reservation portal for the University of Phayao (มหาวิทยาลัยพะเยา), Thailand. The design system balances institutional trustworthiness with a welcoming, approachable feel tailored for faculty, staff, students, and older users. It uses a clean light-mode visual hierarchy anchored by regal UP Purple, crisp white cards, warm gold highlights for primary actions, and generous Thai typography with clear contrast and comfortable touch targets.

## Colors

The palette pairs University of Phayao's signature deep purple (`#5B2D86` / `#43116E`) with warm academic gold (`#FECE57` / `#775A00`) on clean, soft lavender-tinted white surfaces (`#FFF7FE` and `#FFFFFF`). High-contrast foreground pairs ensure readability for older users across all surfaces.

- **Primary:** Deep UP Purple (`#43116E` and `#5B2D86`) used for navigation highlights, primary headers, brand badges, and key interactive outlines.
- **Secondary (Gold Accent):** Warm academic gold (`#FECE57` container with `#3E2E00` dark-gold text, and `#775A00` for accessible text/borders) used for primary call-to-action buttons, active tab underlines, and section accent bars.
- **Surfaces:** Crisp pure white (`#FFFFFF`) for elevated service cards against a soft lavender-white page canvas (`#FFF7FE` / `#FAF1FA`).

```yaml
colors:
  gold-accent: "#F2B705"
  purple-tint: "#F0DBFF"
  light:
    primary: "#43116E"
    on-primary: "#FFFFFF"
    primary-container: "#5B2D86"
    on-primary-container: "#FFFFFF"
    secondary: "#775A00"
    on-secondary: "#FFFFFF"
    secondary-container: "#FECE57"
    on-secondary-container: "#3E2E00"
    tertiary: "#3D2B00"
    on-tertiary: "#FFFFFF"
    tertiary-container: "#594000"
    on-tertiary-container: "#D0AD65"
    error: "#BA1A1A"
    on-error: "#FFFFFF"
    error-container: "#FFDAD6"
    on-error-container: "#93000A"
    background: "#FFF7FE"
    on-background: "#1E1A20"
    surface: "#FFF7FE"
    surface-dim: "#E0D7E0"
    surface-bright: "#FFF7FE"
    surface-container-lowest: "#FFFFFF"
    surface-container-low: "#FAF1FA"
    surface-container: "#F4EBF4"
    surface-container-high: "#EEE6EE"
    surface-container-highest: "#E8E0E8"
    on-surface: "#1E1A20"
    surface-variant: "#EADFEE"
    on-surface-variant: "#4B4450"
    outline: "#7D7481"
    outline-variant: "#CEC3D2"
    inverse-surface: "#332F35"
    inverse-on-surface: "#F7EEF7"
    inverse-primary: "#DEB7FF"
  dark:
    primary: "#DEB7FF"
    on-primary: "#461570"
    primary-container: "#5B2D86"
    on-primary-container: "#CF9DFD"
    secondary: "#EFC04B"
    on-secondary: "#3E2E00"
    secondary-container: "#B38B14"
    on-secondary-container: "#251A00"
    tertiary: "#E7C178"
    on-tertiary: "#402D00"
    tertiary-container: "#594000"
    on-tertiary-container: "#D0AD65"
    error: "#FFB4AB"
    on-error: "#690005"
    error-container: "#93000A"
    on-error-container: "#FFDAD6"
    background: "#151218"
    on-background: "#E8E0E8"
    surface: "#151218"
    surface-dim: "#151218"
    surface-bright: "#3C383E"
    surface-container-lowest: "#100D13"
    surface-container-low: "#1E1A20"
    surface-container: "#221E24"
    surface-container-high: "#2D292F"
    surface-container-highest: "#38333A"
    on-surface: "#E8E0E8"
    surface-variant: "#4B4450"
    on-surface-variant: "#CEC3D2"
    outline: "#978D9B"
    outline-variant: "#4B4450"
    inverse-surface: "#E8E0E8"
    inverse-on-surface: "#332F35"
    inverse-primary: "#7749A2"
```

## Typography

A dual-font Thai pairing optimized for both institutional presence and senior-friendly legibility. **Prompt** provides clean, rounded geometric Thai headlines that echo the university banner, while **Noto Sans Thai** delivers open, highly legible Thai body copy, labels, and navigation items at generous sizes (`16px` base body) with comfortable line heights (`1.5x`–`1.6x`). **Source Code Pro** is used for telephone extensions, booking IDs, and numeric codes.

```yaml
typography:
  display-lg:
    fontFamily: "Prompt"
    fontSize: 48px
    fontWeight: 700
    lineHeight: 58px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Prompt"
    fontSize: 32px
    fontWeight: 700
    lineHeight: 40px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: "Prompt"
    fontSize: 32px
    fontWeight: 700
    lineHeight: 42px
    letterSpacing: 0px
  headline-md:
    fontFamily: "Prompt"
    fontSize: 24px
    fontWeight: 600
    lineHeight: 34px
    letterSpacing: 0px
  title-lg:
    fontFamily: "Prompt"
    fontSize: 20px
    fontWeight: 600
    lineHeight: 28px
    letterSpacing: 0px
  title-md:
    fontFamily: "Prompt"
    fontSize: 18px
    fontWeight: 600
    lineHeight: 26px
    letterSpacing: 0px
  body-lg:
    fontFamily: "Noto Sans Thai"
    fontSize: 18px
    fontWeight: 400
    lineHeight: 28px
    letterSpacing: 0px
  body-md:
    fontFamily: "Noto Sans Thai"
    fontSize: 16px
    fontWeight: 400
    lineHeight: 24px
    letterSpacing: 0px
  body-sm:
    fontFamily: "Noto Sans Thai"
    fontSize: 14px
    fontWeight: 400
    lineHeight: 22px
    letterSpacing: 0px
  label-lg:
    fontFamily: "Noto Sans Thai"
    fontSize: 16px
    fontWeight: 600
    lineHeight: 22px
    letterSpacing: 0px
  label-md:
    fontFamily: "Noto Sans Thai"
    fontSize: 14px
    fontWeight: 600
    lineHeight: 20px
    letterSpacing: 0px
  label-sm:
    fontFamily: "Noto Sans Thai"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0px
  mono-md:
    fontFamily: "Source Code Pro"
    fontSize: 15px
    fontWeight: 600
    lineHeight: 22px
    letterSpacing: 0px
```

## Layout & Spacing

The layout uses a centered **Fixed-Max-Width Grid** (`max-w-7xl` / `1280px`) on desktop with generous side margins (`24px`–`32px`), collapsing smoothly to a single-column **Fluid Grid** on mobile (`390px`) with `16px` horizontal padding. A strict `8px` spacing scale (with `4px` micro-steps) keeps cards, navigation pills, and section headers aligned. Service cards sit in a 4-column equal-height grid on desktop (`lg:grid-cols-4`), 2-column on tablet (`sm:grid-cols-2`), and 1-column on mobile (`grid-cols-1`).

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 16px
  gutter-lg: 24px
  gutter-xl: 32px
  section: 48px
  page-margin: 24px
```

## Elevation & Depth

Hierarchy relies on soft **Tonal Layers** and gentle **Ambient Shadows** tinted with deep purple (`rgba(67, 17, 110, 0.08)`). Service cards rest on pure white (`surface-container-lowest`) with subtle 1px `outline-variant` borders and soft ambient elevation, lifting slightly on hover. The hero banner uses a rich, high-contrast purple gradient scrim on the left to guarantee white and gold text legibility over campus photography.

## Shapes

Friendly, welcoming rounded geometry throughout: large `24px` (`xl`) corners on the hero banner and service cards, `12px` (`md`) on brand badges and icon containers, and `9999px` (`full`) pill shapes on all navigation tabs, primary/secondary buttons, and status indicators.

```yaml
rounded:
  sm: 6px
  DEFAULT: 12px
  md: 16px
  lg: 20px
  xl: 24px
  full: 9999px
```

## Motion & Micro-interaction

Motion is calm, predictable, and respectful of older users. Interactive state changes (button hovers, card elevation shifts, focus rings) complete in `150ms` with `ease-out`. Carousel transitions and mobile drawer reveals use `250ms` deceleration curves. All animations respect `prefers-reduced-motion` and animate only `transform`, `opacity`, and `color`.

```yaml
motion:
  state-change:
    duration: 150ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 250ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 150ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
```

## Voice & Content Strategy

All interface copy is written in polite, clear, and encouraging **Thai** (ภาษาไทยสุภาพและเข้าใจง่าย), avoiding technical jargon so older faculty and staff can navigate effortlessly.

- **Tone of voice:** Welcoming, official yet approachable, and reassuring.
- **Button labels:** Clear action verbs with directional cues (e.g., `ขอใช้รถตู้ →`, `ยื่นคำขอ →`, `ดูรายการ →`, `ดูปฏิทิน →`, `เปิดแผนที่ →`, `เข้าสู่ระบบ`).
- **Accessibility:** Minimum `16px` body text, `44px`+ touch targets on all buttons and links, high-contrast labels, and clear focus indicators.

## Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Typography** → `@components/typography.html` — `typography-display`, `typography-body`, `typography-label`
