/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { inject, provide, reactive, ref, type InjectionKey, type Ref } from 'vue';
import { Api, ApiError } from '../core/api';
import { say } from '../core/channel';
import { errorText, isLocale, text, tooLargeText, type Locale, type TextKey } from '../core/i18n';
import { Library } from '../core/library';
import type { MediaFile, PickerRequest } from '../core/types';
import { refusalOf, Uploads } from '../core/uploads';
import { remember, remembered } from './memory';

export interface Notice {
	text: string;
	isError: boolean;
}

export interface Context {
	library: Library;
	uploads: Uploads;
	picker: PickerRequest | null;
	locale: Ref<Locale>;
	notice: Ref<Notice | null>;
	t: (key: TextKey, values?: Record<string, string | number>) => string;
	explain: (error: unknown) => string;
	tell: (message: string, isError?: boolean) => void;
	/** Runs something for the user; true when it worked, otherwise the reason is shown. */
	attempt: (work: () => Promise<unknown>) => Promise<boolean>;
	upload: (files: Iterable<File>) => void;
	setLocale: (locale: Locale) => void;
	insert: (files: MediaFile[]) => void;
	leave: () => void;
}

const KEY: InjectionKey<Context> = Symbol('media');

export function createContext(address: string, picker: PickerRequest | null): Context {
	const api = new Api(address, picker?.csrf ?? null);
	const types = picker?.types ?? [];
	const library = reactive(new Library(api, types)) as Library;
	const locale = ref<Locale>(firstLocale());
	const notice = ref<Notice | null>(null);
	let timer = 0;

	const uploads = reactive(
		new Uploads(api, (folder, files) => {
			if (library.folder === folder && library.search === '') {
				void library.show(files);
			}
		}),
	) as Uploads;

	const explain = (error: unknown): string => errorText(locale.value, error);
	const tell = (message: string, isError = false): void => {
		window.clearTimeout(timer);
		notice.value = { text: message, isError };
		timer = window.setTimeout(() => (notice.value = null), isError ? 8000 : 2500);
	};

	const context: Context = {
		library,
		uploads,
		picker,
		locale,
		notice,
		explain,
		tell,
		t: (key, values) => text(locale.value, key, values),
		attempt: async (work) => {
			try {
				await work();

				return true;
			} catch (error) {
				tell(explain(error), true);

				return false;
			}
		},
		upload: (files) => {
			const { settings } = library;
			if (settings === null || !library.may('Upload')) {
				return;
			}

			const accepted: File[] = [];
			const refused: { name: string; reason: string }[] = [];
			for (const file of files) {
				const refusal = refusalOf(file, settings, types);
				if (refusal === null) {
					accepted.push(file);
				} else {
					refused.push({
						name: file.name,
						reason: refusal === 'too_large' ? tooLargeText(locale.value, settings.maxBytes) : explain(new ApiError('file_type', '')),
					});
				}
			}
			void uploads.add(library.folder, accepted);
			refused.forEach(({ name, reason }) => uploads.fail(name, reason));
		},
		setLocale: (value) => {
			locale.value = value;
			document.documentElement.lang = value;
			remember('locale', value);
		},
		insert: (files) => say(window.parent, { type: 'chosen', files }),
		leave: () => say(window.parent, { type: 'closed' }),
	};
	document.documentElement.lang = locale.value;
	provide(KEY, context);

	return context;
}

export function useMedia(): Context {
	const context = inject(KEY);
	if (context === undefined) {
		throw new Error('This component belongs inside App.vue.');
	}

	return context;
}

/** What the address asks for, then what the user chose before, then the language of the browser. */
function firstLocale(): Locale {
	const candidates = [document.documentElement.dataset.locale, remembered('locale'), navigator.language.slice(0, 2)];

	return candidates.find(isLocale) ?? 'en';
}
