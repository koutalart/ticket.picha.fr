export const LEGAL_SLUGS = ["mentions-legales", "cgu", "cgv", "confidentialite", "cookies"] as const;

export type LegalSlug = typeof LEGAL_SLUGS[number];

export const isLegalSlug = (slug: string | undefined): slug is LegalSlug =>
    !!slug && (LEGAL_SLUGS as readonly string[]).includes(slug);
