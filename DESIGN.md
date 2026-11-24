<!-- SEED: established with the user before implementation; re-run $impeccable document once there's code to capture the actual tokens and components. -->

---

name: Car Market
description: A modern, approachable automotive marketplace design direction.
---

# Design System: Car Market

## Overview

Car Market follows a Hybrid Modern Automotive Marketplace direction:
professional and premium but approachable, with practical marketplace
functionality and balanced visual density.

Vehicle photography and clear vehicle information lead the experience.
Layouts should support efficient browsing and selling across desktop and
mobile, with consistent, accessible interactions.

This document describes the approved target direction and starting values.
It does not claim that the existing interface already implements them.
Surface compositions and implementation details remain subject to visual
review and approval.

The shared header and navigation will be the first incremental technical
implementation. The homepage will be the first major page redesign and
approved visual concept; the public vehicle catalogue will follow it.
Revisit this document using Impeccable's document workflow once the approved
design system has been implemented.

## Colors

Use predominantly light surfaces, navy foreground text, and restrained
blue accents.

| Role          | Starting value | Intended use                                    |
| ------------- | -------------- | ----------------------------------------------- |
| Primary       | `#1D4ED8`      | Primary actions, links, and selected indicators |
| Primary hover | `#1E40AF`      | Hover state for primary actions                 |
| Foreground    | `#0F172A`      | Headings and primary text                       |
| Muted text    | `#64748B`      | Supporting text on light surfaces               |
| Canvas        | `#F8FAFC`      | Page background                                 |
| Surface       | `#FFFFFF`      | Cards and other content surfaces                |
| Border        | `#CBD5E1`      | Subtle decorative separation                    |
| Focus         | `#1D4ED8`      | Visible focus indication against light surfaces |

White text on primary and primary-hover backgrounds is an approved starting
pairing. Muted text on canvas is close to the normal-text contrast threshold;
avoid reducing its opacity or contrast.

The border color alone is not sufficient to identify an essential control
boundary. Use appropriately contrasting boundaries for essential form
controls and test accessible focus states during implementation. A focus
ring adjacent to a primary-blue control needs a contrasting separation.

## Typography

Retain Instrument Sans initially, with an appropriate sans-serif fallback.

- Body text: 16px.
- Page headings: 30–36px.
- Section headings: 20–24px.
- Supporting text: 14px.

Resolve weights and line heights during implementation and visual review.
Keep pricing and vehicle details easy to scan.

## Layout

Use purposeful whitespace and balanced, professional density.

- Maximum content width: 80rem.
- Mobile gutters: 16px.
- Desktop gutters: 24–32px.
- Card padding: 16–24px.
- Section spacing: 24–32px.
- Use the project's existing Tailwind responsive breakpoints.

Review layouts at mobile and desktop sizes. Resolve page-specific structure
and exact spacing during implementation and visual review.

## Elevation & Depth

Use subtle borders and restrained shadows. Resolve exact elevation values
during implementation and visual review against the approved visual concept.

## Shapes

Use control radii of 6–8px and card radii of 10–12px. Select exact values
within those ranges when component designs are approved.

## Do's and Don'ts

### Do

- Prioritize usability and clear vehicle discovery.
- Make vehicle photography, pricing, and key information prominent.
- Target WCAG 2.2 AA and maintain responsive, consistent interactions.
- Resolve component states during implementation and visual review.
- Optimize image loading and frontend performance.
- Review and approve visual concepts before implementing major page
  redesigns.

### Don't

- Introduce generic AI-generated visual patterns.
- Rely on excessive gradients, shadows, animation, or decoration.
- Treat the legacy interface as the target design authority.
- Let visual changes alter existing marketplace behavior.
