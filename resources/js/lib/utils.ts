import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function normalizeSearchText(value: string | number | null | undefined): string {
    return (value === null || value === undefined ? '' : String(value))
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

export function matchesSearch(
    query: string,
    ...fields: Array<string | number | null | undefined>
): boolean {
    const normalizedQuery = normalizeSearchText(query);
    if (!normalizedQuery) {
        return true;
    }

    return fields.some((field) => normalizeSearchText(field).includes(normalizedQuery));
}
