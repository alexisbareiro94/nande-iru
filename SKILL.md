
---
name: material-inspired-ui
description: Design and implement modern web application interfaces using a custom visual identity inspired by the foundational principles of Material Design and Material Expressive, with flat colors, Tailwind CSS v4 and consistent reusable components.
---

# Material Inspired UI

## 1. Design Philosophy

Create modern, expressive, clean and functional web interfaces.

Use the foundational design principles of Google Material Design and Material Expressive as inspiration, without reproducing Google's visual identity or implementing Material Design literally.

The result must have its own visual identity.

Core principles:
- Clear visual hierarchy.
- Expressive but controlled shapes.
- Generous and intentional spacing.
- Strong typography.
- Consistent component behavior.
- Flat and solid colors.
- Functional and accessible interactions.
- Clean and modern compositions.

## 2. Color System

Primary colors:

- Primary: #221BE7
- Neutral: #B1B1B1

Supporting colors:

- Background: #F5F5F5
- Surface: #FFFFFF
- Foreground: #1A1A1A
- Muted: #757575
- Border: #E5E5E5

Rules:
- Use #221BE7 for primary actions, active states and important visual emphasis.
- Use #B1B1B1 for neutral elements, secondary surfaces and supporting details.
- Use solid colors exclusively.
- Never use gradients.
- Avoid unnecessary decorative colors.
- Maintain sufficient contrast and accessibility.
- Do not use #B1B1B1 as small text on white backgrounds.

## 3. Visual Language

### Shapes
- Use rounded corners consistently.
- Prefer generous radii for cards and larger containers.
- Use pill-shaped buttons selectively.
- Avoid excessive rounding on every element.
- Maintain a consistent radius scale.

### Surfaces
- Prefer flat surfaces.
- Use subtle borders to separate content.
- Use shadows sparingly.
- Avoid glassmorphism.
- Avoid neumorphism.
- Avoid unnecessary layers and decorative effects.

### Typography
- Prefer Inter or a similar modern sans-serif.
- Establish a clear hierarchy between headings, subtitles and body text.
- Use font weights intentionally.
- Avoid excessive font sizes and weights.

### Icons
- Prefer Lucide icons.
- Use consistent icon sizes and stroke weights.
- Avoid mixing different icon libraries.

## 4. Layout and Composition

- Design with a clear visual hierarchy.
- Use consistent spacing throughout the application.
- Prefer organized layouts and meaningful groupings.
- Use whitespace intentionally.
- Avoid unnecessary visual clutter.
- Make important information easy to identify.
- Use responsive layouts with a mobile-first approach.

## 5. Components

Create consistent, reusable components.

Important components:
- Buttons
- Cards
- Inputs
- Selects
- Dialogs
- Dropdowns
- Navigation
- Sidebars
- Tabs
- Badges
- Tables
- Notifications
- Empty states

Components must include appropriate interaction states:

- Default
- Hover
- Focus
- Active
- Disabled
- Loading
- Error, when applicable

Do not create components that look decorative but lack a functional purpose.

## 6. Tailwind CSS v4

Use Tailwind CSS v4 conventions.

- Define design tokens using @theme.
- Use CSS variables for reusable design values.
- Prefer utility classes over unnecessary custom CSS.
- Avoid arbitrary values when an existing design token is available.
- Keep styles consistent across components.
- Do not use deprecated Tailwind configuration patterns.
- Avoid installing additional UI libraries unless explicitly requested.

## 7. Interaction and Accessibility

- Every interactive element must communicate its behavior.
- Use visible focus indicators.
- Provide accessible labels.
- Use semantic HTML.
- Ensure keyboard navigation.
- Maintain sufficient contrast.
- Use transitions subtly and purposefully.
- Respect prefers-reduced-motion.

## 8. Responsive Design

Every interface must work correctly on:

- Mobile devices.
- Tablets.
- Desktop screens.

Do not simply shrink desktop layouts.
Adapt navigation, spacing, component arrangement and information hierarchy to each screen size.

## 9. Strict Visual Restrictions

NEVER:
- Use gradients.
- Use excessive shadows.
- Use glassmorphism.
- Copy Google's Material components literally.
- Introduce random accent colors.
- Overuse pill-shaped elements.
- Add decorative elements without purpose.
- Create generic dashboard layouts without considering the application's context.
- Sacrifice usability for visual appearance.

## 10. Design Decision Process

Before implementing a screen:

1. Understand the purpose of the screen.
2. Identify its main actions and information.
3. Establish the visual hierarchy.
4. Select the appropriate layout.
5. Reuse existing design tokens and components.
6. Implement responsive behavior.
7. Verify accessibility and interaction states.
8. Ensure visual consistency with the rest of the application.

The final result should feel like a cohesive, professionally designed product with its own identity, inspired by Material Design principles but not visually dependent on Google's design system.
