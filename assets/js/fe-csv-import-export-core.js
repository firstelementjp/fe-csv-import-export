/**
 * FE CSV Import & Export Admin Scripts - Core
 *
 * Common utilities and functions shared across all modules.
 *
 */

/**
 * WordPress i18n fallback function
 *
 * Provides fallback for WordPress i18n when not available.
 *
 * @param {string} text - The text to translate
 * @return {string} The translated text or original text
 */
function __(text) {
	if (window.wp && window.wp.i18n && window.wp.i18n.__) {
		return window.wp.i18n.__('fe-csv-import-export', text);
	}
	// Fallback: return original text (will be translated by PHP if needed)
	return text;
}

/**
 * Debug logging function
 *
 * Logs messages to console when debug mode is enabled.
 *
 * @param {string} message - The message to log
 * @param {string} type    - Log type (info, warn, error)
 */
function feCsvImportExportLog(message, type = 'info') {
	if (window.feCsvImportExport && window.feCsvImportExport.debug) {
		const timestamp = new Date().toISOString();
		const logMessage = `[FE CSV Import & Export] ${message}`;

		switch (type) {
			case 'warn':
				console.warn(logMessage, timestamp);
				break;
			case 'error':
				console.error(logMessage, timestamp);
				break;
			default:
				console.info(logMessage, timestamp);
		}
	}
}

/**
 * Initialize logging system
 *
 * Sets up logging functionality for import/export operations.
 * Preserves initial messages while clearing old entries.
 */
function initLoggingSystem() {
	// Don't clear logs on page load - preserve initial messages
	// The initial messages are hardcoded in HTML and should remain visible
}

/**
 * Format file size in human readable format
 *
 * @param {number} bytes File size in bytes
 * @return {string} Formatted file size
 */
function formatFileSize(bytes) {
	if (bytes === 0) {
		return '0 Bytes';
	}

	const k = 1024;
	const sizes = ['Bytes', 'KB', 'MB', 'GB'];
	const i = Math.floor(Math.log(bytes) / Math.log(k));

	return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

/**
 * WordPress POST request helper
 *
 * @param {string} action - WordPress AJAX action
 * @param {Object} data   - Data to send
 * @return {Promise} Response promise
 */
async function wpPost(action, data) {
	const formData = new URLSearchParams({
		action,
		...data,
	});

	return fetch(feCsvImportExport.ajaxUrl, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/x-www-form-urlencoded',
		},
		body: formData,
	});
}

/**
 * Input types that are never persisted.
 *
 * Hidden inputs are not user-controlled and file inputs cannot be restored
 * for security reasons, so both are always skipped.
 *
 * @type {string[]}
 */
const FE_CSV_FORM_STATE_SKIP_TYPES = [
	'file',
	'hidden',
	'submit',
	'button',
	'reset',
	'image',
];

/**
 * Collect the current state of persistable fields inside a form.
 *
 * @param {HTMLFormElement} form         Form element to scan.
 * @param {string[]}        excludeNames Field names to exclude.
 * @return {Object} Map of field name to serialized state.
 */
function collectFormState(form, excludeNames) {
	const state = {};
	const fields = form.querySelectorAll('input, select, textarea');

	fields.forEach(field => {
		const name = field.name;
		if (!name || excludeNames.includes(name)) {
			return;
		}
		const type = (field.type || '').toLowerCase();
		if (FE_CSV_FORM_STATE_SKIP_TYPES.includes(type)) {
			return;
		}

		if (type === 'radio') {
			if (field.checked) {
				state[name] = field.value;
			} else if (!(name in state)) {
				// Keep the key present even when no radio in the group is checked.
				state[name] = '';
			}
		} else if (type === 'checkbox') {
			state[name] = field.checked ? '1' : '0';
		} else {
			state[name] = field.value;
		}
	});

	return state;
}

/**
 * Restore and persist the state of user-editable fields inside a form.
 *
 * The last touched state is stored in localStorage as a JSON map keyed by
 * field name, and restored on the next page load. Fields whose names are
 * listed in excludeNames (e.g. safety-sensitive switches like Dry Run) are
 * neither restored nor persisted.
 *
 * @param {string}   formSelector CSS selector of the target form.
 * @param {string}   storageKey   localStorage key for the serialized state.
 * @param {string[]} excludeNames Field names to exclude from persistence.
 */
function initFormStatePersistence(formSelector, storageKey, excludeNames = []) {
	const form = document.querySelector(formSelector);
	if (!form || form.dataset.feCsvImportExportFormPersistInit === 'true') {
		return;
	}
	form.dataset.feCsvImportExportFormPersistInit = 'true';

	let saved = {};
	try {
		saved = JSON.parse(window.localStorage.getItem(storageKey)) || {};
	} catch (e) {
		// localStorage may be unavailable or corrupted; fall back to defaults.
	}

	const fields = form.querySelectorAll('input, select, textarea');
	fields.forEach(field => {
		const name = field.name;
		if (!name || excludeNames.includes(name) || !(name in saved)) {
			return;
		}
		const type = (field.type || '').toLowerCase();
		if (FE_CSV_FORM_STATE_SKIP_TYPES.includes(type)) {
			return;
		}

		if (type === 'radio') {
			if (field.value === saved[name]) {
				field.checked = true;
			}
		} else if (type === 'checkbox') {
			field.checked = saved[name] === '1';
		} else if (field.tagName === 'SELECT') {
			// Only restore values that still exist as options.
			const escaped =
				typeof CSS !== 'undefined' && CSS.escape
					? CSS.escape(saved[name])
					: saved[name];
			if (saved[name] !== '' && form.querySelector(`select[name="${name}"] option[value="${escaped}"]`)) {
				field.value = saved[name];
			}
		} else {
			field.value = saved[name];
		}
	});

	form.addEventListener('change', () => {
		try {
			window.localStorage.setItem(
				storageKey,
				JSON.stringify(collectFormState(form, excludeNames))
			);
		} catch (e) {
			// Persistence is best effort; ignore storage failures.
		}
	});
}

// Export for use in other modules
window.FeCsvImportExportCore = {
	__,
	feCsvImportExportLog,
	initLoggingSystem,
	formatFileSize,
	wpPost,
	initFormStatePersistence,
};
