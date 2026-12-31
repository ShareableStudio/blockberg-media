/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

export type Kind = 'image' | 'video' | 'audio' | 'document';

export type Permission =
	| 'View'
	| 'Upload'
	| 'CreateFolder'
	| 'Rename'
	| 'Move'
	| 'Copy'
	| 'Delete'
	| 'EditImage'
	| 'EditDetails';

export interface MediaFile {
	id: string;
	url: string;
	alt: string;
	width: number | null;
	height: number | null;
	mime: string;
	name: string;
	size: number;
	caption: string;
	type: Kind;
	modified: number;
}

export interface MediaFolder {
	id: string;
	name: string;
	modified: number;
}

export interface Settings {
	types: Partial<Record<Kind, string[]>>;
	editable: string[];
	maxBytes: number;
	uploadFromUrl: boolean;
	slugNames: boolean;
	csrfToken: string;
}

export interface FolderPage {
	folder: string;
	can: Permission[];
	folders: MediaFolder[];
	files: MediaFile[];
	total: number;
	page: number;
	pages: number;
}

export interface Crop {
	x: number;
	y: number;
	width: number;
	height: number;
}

export interface ImageChange {
	rotate: number;
	flipHorizontal: boolean;
	flipVertical: boolean;
	crop: Crop | null;
	maxWidth: number | null;
	maxHeight: number | null;
	asCopy: boolean;
}

/** What the user has to confirm before something is done. The texts are plain text, in the language of the application. */
export interface Question {
	text: string;
	lines: { text: string; url: string | null }[];
	button: string | null;
	/** Of the library itself, so the screens say it in their own language. */
	code?: 'hidden_files';
	count?: number;
}

/** A second token, for a framework that checks one of its own before the library is asked. */
export interface CsrfHeader {
	header: string;
	token: string;
}

/** What the page that opens the picker asks for. */
export interface PickerRequest {
	multiple: boolean;
	types: string[];
	folder: string;
	csrf: CsrfHeader | null;
	/** The page shows the library in a frame of its own, with its own close button. */
	hasFrame: boolean;
}
