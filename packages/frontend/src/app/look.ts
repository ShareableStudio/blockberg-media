/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

/** What the application set for its own look. The page brings it, in `data-` values of the element of the screens. */
export interface Look {
	/** Null: the name of the library. Empty: no heading. */
	title: string | null;
	logo: string | null;
	/** The application fixed the language, so the user can't change it. */
	hasFixedLocale: boolean;
}

export function lookOf(data: DOMStringMap): Look {
	return { title: data.title ?? null, logo: data.logo ?? null, hasFixedLocale: data.fixedLocale !== undefined };
}
