/**
 * FE CSV Import & Export Admin Scripts - Import
 *
 * Handles CSV import functionality with AJAX chunked processing.
 *
 */

/**
 * Restore and persist the import form state with localStorage.
 *
 * The last touched state of user-editable fields (post type, Update Existing,
 * taxonomy format, ...) is restored on load. The Dry Run checkbox is
 * deliberately excluded so every import starts as a real import unless the
 * user explicitly opts in again.
 *
 * Update Existing defaults to checked on first use because most imports are
 * round-trip edits of exported posts; the legacy single-key storage is
 * migrated into the shared form state key.
 */
function initUpdateExistingPersistence() {
	if (
		!window.FeCsvImportExportCore ||
		!window.FeCsvImportExportCore.initFormStatePersistence
	) {
		return;
	}

	const storageKey = 'feCsvImportExportImportFormState';
	const legacyKey = 'feCsvImportExportUpdateExisting';

	try {
		if (window.localStorage.getItem(storageKey) === null) {
			const legacy = window.localStorage.getItem(legacyKey);
			if (legacy !== null) {
				window.localStorage.setItem(
					storageKey,
					JSON.stringify({
						fe_csv_import_export_import_update_existing: legacy,
					})
				);
			}
		}
		window.localStorage.removeItem(legacyKey);
	} catch (e) {
		// localStorage may be unavailable; migration is best effort.
	}

	window.FeCsvImportExportCore.initFormStatePersistence(
		'#fe-csv-import-export-ajax-import-form',
		storageKey,
		[ 'fe_csv_import_export_import_dry_run' ]
	);
}

/**
 * Initialize file upload drag/drop interactions and button bindings.
 */
function initFileUpload() {
	initUpdateExistingPersistence();

	const uploadArea = document.querySelector('#csv-file-upload');
	const fileInput = document.querySelector('#ajax_csv_file');

	if (!uploadArea || !fileInput) {
		return;
	}

	// Prevent multiple event listener registrations
	if (uploadArea.dataset.feCsvImportExportInitialized === 'true') {
		return;
	}

	// Mark as initialized
	uploadArea.dataset.feCsvImportExportInitialized = 'true';

	const fileInfo = document.querySelector('#csv-file-info');
	const removeBtn = document.querySelector('#remove-file-btn');

	// File selection change event first
	fileInput.addEventListener('change', e => {
		if (e.target.files.length > 0) {
			handleFileSelect(e.target.files[0]);
		}
	});

	// Click to upload - prevent duplicate clicks
	let isClicking = false;

	uploadArea.addEventListener(
		'click',
		function () {
			if (isClicking) {
				return;
			}

			isClicking = true;

			// Use setTimeout to ensure proper timing
			setTimeout(() => {
				try {
					fileInput.click();
				} catch (error) {
					console.error('Error calling fileInput.click():', error);
				} finally {
					// Reset flag after a short delay
					setTimeout(() => {
						isClicking = false;
					}, 100);
				}
			}, 0);
		},
		false
	);

	// Drag and drop
	uploadArea.addEventListener('dragover', e => {
		e.preventDefault();
		uploadArea.classList.add('dragover');
	});

	uploadArea.addEventListener('dragleave', () => {
		uploadArea.classList.remove('dragover');
	});

	uploadArea.addEventListener('drop', e => {
		e.preventDefault();
		uploadArea.classList.remove('dragover');

		const files = e.dataTransfer.files;
		if (files.length > 0) {
			// Reflect the dropped file on the input so it is sent with the request.
			try {
				fileInput.files = files;
				droppedFile = null;
			} catch (error) {
				droppedFile = files[0];
			}
			handleFileSelect(files[0]);
		}
	});

	// Remove file
	if (removeBtn) {
		removeBtn.addEventListener('click', () => {
			fileInput.value = '';
			droppedFile = null;
			fileInfo.classList.remove('visible');
			uploadArea.classList.remove('file-selected');
		});
	}

	const highSpeedImportBtn = document.querySelector('#high-speed-import-btn');
	if (highSpeedImportBtn) {
		const directSqlEnabled = Boolean(
			feCsvImportExport && feCsvImportExport.enableDirectSqlImport
		);
		if (!directSqlEnabled) {
			highSpeedImportBtn.disabled = true;
			highSpeedImportBtn.style.display = '';
			if (feCsvImportExport && feCsvImportExport.highSpeedImportText) {
				highSpeedImportBtn.textContent = feCsvImportExport.highSpeedImportText;
			}
		} else {
			highSpeedImportBtn.disabled = false;
			highSpeedImportBtn.addEventListener('click', e => {
				e.preventDefault();
				startAjaxImport('direct_sql');
			});
		}
	}
}

// Global variables for import state
let importSession = null;
let droppedFile = null;
let importLogPollingTimer = null;
let importLogPollingAbortController = null;
let importLogPollingPromise = null;
let importLogLastId = 0;
let isImportCancelled = false;
let currentEnableLogs = '0';
let currentDryRun = '0';

let currentImportMethod = 'wp_compatible';

// Dry Run diff accumulation across chunks
let dryRunDiffRows = [];
let dryRunDiffTotal = 0;
let dryRunDiffSummary = null;

// Global cumulative counters for accurate tracking
let globalCumulativeCreated = 0;
let globalCumulativeUpdated = 0;
let globalCumulativeErrors = 0;

/**
 * Helper function to truncate titles to the specified length.
 *
 * @param {string} title          Original title.
 * @param {number} [maxLength=20] Maximum characters to keep.
 * @return {string} Truncated title.
 */
function truncateTitle(title, maxLength = 20) {
	if (!title || title.length <= maxLength) {
		return title;
	}
	return title.substring(0, maxLength) + '...';
}

/**
 * Escape HTML entities in a string.
 *
 * @param {string} str Source string.
 * @return {string} Escaped string.
 */
function escapeHtml(str) {
	return String(str)
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#039;');
}

/**
 * Split a log entry into meta prefix and title body.
 *
 * @param {string} message Log message text.
 * @return {{meta: string, title: string}} Parsed parts.
 */
function splitMetaAndTitle(message) {
	const text = String(message || '');
	if (text.startsWith('[')) {
		const closeIndex = text.indexOf(']');
		if (closeIndex > 0) {
			return {
				meta: text.slice(0, closeIndex + 1),
				title: text.slice(closeIndex + 1),
			};
		}
	}
	return {
		meta: '',
		title: text,
	};
}

/**
 * Append a real-time import log entry to the appropriate panel.
 *
 * @param {Object} params         Log parameters.
 * @param {string} params.message Log message text.
 * @param {string} params.level   Severity level.
 * @param {string} params.action  Action identifier.
 * @param {string} params.status  Status string (success/error).
 */
function appendImportRealtimeLog({ message, level, action, status }) {
	const panelsRoot = document.querySelector('.fe-csv-import-export-logs-area');
	if (!panelsRoot) {
		addLogEntry(message, level, 'import');
		return;
	}

	const updateExisting = document.querySelector(
		'input[name="fe_csv_import_export_import_update_existing"]'
	)?.checked;
	let panelKey = updateExisting ? 'updated' : 'created';
	if ('error' === status) {
		panelKey = 'errors';
	} else if ('update' === action) {
		panelKey = 'updated';
	} else if ('create' === action) {
		panelKey = 'created';
	}

	const logContent = document.querySelector(
		`.fe-csv-import-export-logs-area .log-panel[data-panel="${panelKey}"] .log-content`
	);
	if (!logContent) {
		addLogEntry(message, level, 'import');
		return;
	}

	const maxLogEntries = feCsvImportExport.maxLogEntries || 30;
	if (logContent.children.length >= maxLogEntries) {
		logContent.removeChild(logContent.firstChild);
	}

	const logEntry = document.createElement('div');
	const actualLevel = action === 'update' ? 'update' : level;
	logEntry.className = `log-entry log-${actualLevel} log-import`;
	const timestamp = new Date().toLocaleTimeString();
	const parts = splitMetaAndTitle(message);
	const safeMeta = escapeHtml(parts.meta);
	const safeTitle = escapeHtml(parts.title);
	logEntry.innerHTML = `<span class="log-time">[${timestamp}]</span><span class="log-message"><span class="log-meta">${safeMeta}</span><span class="log-title">${safeTitle}</span></span>`;
	logContent.appendChild(logEntry);
	logContent.scrollTop = logContent.scrollHeight;
}

/**
 * Stop polling timer and optionally abort active log request.
 *
 * @param {Object}  [options]                   Control flags.
 * @param {boolean} [options.abortRequest=true] Abort the in-flight fetch.
 */
function stopImportLogPolling({ abortRequest = true } = {}) {
	if (importLogPollingTimer) {
		clearInterval(importLogPollingTimer);
		importLogPollingTimer = null;
	}

	if (abortRequest && importLogPollingAbortController) {
		try {
			importLogPollingAbortController.abort();
		} catch (e) {
			// ignore
		}
	}
	importLogPollingAbortController = null;
	importLogPollingPromise = null;
}

/**
 * Fetch latest import logs from the server when logging is enabled.
 *
 * @return {Promise|undefined} Promise resolving when polling completes.
 */
function pollImportLogs() {
	if (isImportCancelled) {
		return Promise.resolve();
	}

	if (currentEnableLogs !== '1') {
		return Promise.resolve();
	}

	if (!importSession) {
		return Promise.resolve();
	}

	if (importLogPollingAbortController) {
		return importLogPollingPromise || Promise.resolve();
	}

	importLogPollingAbortController = new AbortController();
	const logFormData = new URLSearchParams({
		action: 'fe_csv_import_export_ajax_import_logs',
		nonce: feCsvImportExport.nonce,
		import_session: importSession,
		enable_logs: currentEnableLogs,
		after_id: String(importLogLastId),
		limit: '200',
		// Dry run sessions carry no server-side security grant, so the flag
		// lets the pre-import authentication filter allow these read-only polls.
		dry_run: currentDryRun,
	});

	importLogPollingPromise = fetch(feCsvImportExport.ajaxUrl, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/x-www-form-urlencoded',
		},
		body: logFormData,
		signal: importLogPollingAbortController.signal,
	})
		.then(response => response.json())
		.then(data => {
			importLogPollingAbortController = null;
			importLogPollingPromise = null;
			if (!data || !data.success || !data.data) {
				return;
			}

			const payload = data.data;
			if (payload.last_id !== undefined) {
				importLogLastId = Number(payload.last_id) || importLogLastId;
			}

			if (payload.logs && Array.isArray(payload.logs) && payload.logs.length > 0) {
				payload.logs.forEach(item => {
					if (!item || !item.detail) {
						return;
					}
					const detail = item.detail;
					const dryRunPrefixText = String(feCsvImportExport.messages.dryRunPrefix || '');
					const importPrefixText = String(feCsvImportExport.messages.importPrefix || '');
					const actionText =
						detail.action === 'create'
							? String(feCsvImportExport.messages.createAction || '').replace(
									/[：:]\s*$/,
									''
								)
							: String(feCsvImportExport.messages.updateAction || '').replace(
									/[：:]\s*$/,
									''
								);
					const prefixText = currentDryRun === '1' ? dryRunPrefixText : importPrefixText;
					const truncatedTitle = truncateTitle(detail.title);
					const rowText = `${feCsvImportExport.messages.rowLabel}${detail.row}`;
					const metaText = `${prefixText}:${rowText}:${actionText}`;
					const logMessage = `[${metaText}]${truncatedTitle}`;
					let logLevel = 'info';
					if (detail.status === 'error') {
						logLevel = 'error';
					} else if (detail.status === 'success') {
						logLevel = 'success';
					}
					appendImportRealtimeLog({
						message: logMessage,
						level: logLevel,
						action: detail.action,
						status: detail.status,
					});
				});
			}
		})
		.catch(() => {
			importLogPollingAbortController = null;
			importLogPollingPromise = null;
		});

	return importLogPollingPromise;
}

/**
 * Handle file selection and update the UI with file metadata.
 *
 * @param {File} file Selected file.
 */
function handleFileSelect(file) {
	const fileInfo = document.querySelector('#csv-file-info');
	const uploadArea = document.querySelector('#csv-file-upload');
	const fileName = document.querySelector('#csv-file-name');
	const fileSize = document.querySelector('#csv-file-size');

	if (fileInfo && uploadArea && fileName && fileSize) {
		fileName.textContent = file.name;
		fileSize.textContent = FeCsvImportExportCore.formatFileSize(file.size);
		fileInfo.classList.add('visible');
		uploadArea.classList.add('file-selected');
	}
}

/**
 * Start AJAX-based import with the given strategy.
 *
 * @param {string} importMethod Import method ('wp_compatible' or 'direct_sql').
 */
function startAjaxImport(importMethod) {
	currentImportMethod = importMethod || 'wp_compatible';

	// Fall back to the stored dropped file when the input cannot hold it.
	const file = document.querySelector('#ajax_csv_file')?.files[0] || droppedFile;

	if (!file) {
		addLogEntry(feCsvImportExport.messages.noFileSelected, 'error', 'import');
		return;
	}

	// Reset flags for new import
	window.feCsvImportExportLogsDisplayed = false;
	window.feCsvImportExportLogTabsInitialized = false;

	// Reset global cumulative counters
	globalCumulativeCreated = 0;
	globalCumulativeUpdated = 0;
	globalCumulativeErrors = 0;

	// Reset Dry Run diff state
	dryRunDiffRows = [];
	dryRunDiffTotal = 0;
	dryRunDiffSummary = null;
	resetDiffPanel();

	// Prepare tab state before writing initial logs.
	initializeLogTabs();
	window.feCsvImportExportLogTabsInitialized = true;

	// Clear import log
	clearLog('import');
	addLogEntry(feCsvImportExport.messages.startingImport, 'info', 'import');

	// Start progress bar animation immediately
	const progressContainer = document.querySelector('.fe-csv-import-export-progress');
	if (progressContainer) {
		const progressBar = progressContainer.querySelector('.progress-bar');
		if (progressBar) {
			progressBar.classList.add('processing');
			progressBar.classList.remove('completed');
		}
	}

	const postType = document.querySelector('#ajax_import_post_type')?.value || 'post';
	const updateExisting = document.querySelector(
		'input[name="fe_csv_import_export_import_update_existing"]'
	)?.checked
		? '1'
		: '0';
	const taxonomyFormat =
		document.querySelector('input[name="fe_csv_import_export_import_taxonomy_format"]:checked')
			?.value || 'name';
	const dryRun = document.querySelector('input[name="fe_csv_import_export_import_dry_run"]')
		?.checked
		? '1'
		: '0';
	const enableLogs =
		window.feCsvImportExport &&
		window.feCsvImportExport.advancedSettings &&
		window.feCsvImportExport.advancedSettings.enableLogs
			? '1'
			: '0';

	importSession = Math.random().toString(36).slice(2, 14) + Date.now().toString(36);
	currentDryRun = dryRun;
	currentEnableLogs = enableLogs;
	importLogLastId = 0;
	stopImportLogPolling({ abortRequest: true });

	const importBtn = document.querySelector('#ajax-import-csv-btn');
	const cancelBtn = document.querySelector('#ajax-import-cancel-btn');

	// Store original button text
	if (importBtn) {
		importBtn.dataset.originalText = importBtn.textContent;
	}

	// Log import settings
	FeCsvImportExportCore.feCsvImportExportLog(
		feCsvImportExport.messages.fileInfo + ' ' + file.name,
		'debug'
	);
	FeCsvImportExportCore.feCsvImportExportLog(
		feCsvImportExport.messages.fileSize + ' ' + FeCsvImportExportCore.formatFileSize(file.size),
		'debug'
	);
	FeCsvImportExportCore.feCsvImportExportLog(
		feCsvImportExport.messages.postTypeInfo + ' ' + postType,
		'debug'
	);
	addLogEntry(
		feCsvImportExport.messages.updateExistingInfo +
			' ' +
			(updateExisting === '1'
				? feCsvImportExport.messages.yes
				: feCsvImportExport.messages.no),
		'debug',
		'import'
	);

	const startTime = Date.now();
	const abortController = new AbortController();
	isImportCancelled = false;

	const sendImportCancelSignal = () => {
		if (!importSession) {
			return;
		}
		const cancelFormData = new URLSearchParams({
			action: 'fe_csv_import_export_cancel_import',
			nonce: feCsvImportExport.nonce,
			import_session: importSession,
		});

		fetch(feCsvImportExport.ajaxUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded',
			},
			body: cancelFormData,
		}).catch(() => {
			// ignore.
		});
	};

	// Update button states
	if (importBtn) {
		importBtn.disabled = true;
		importBtn.textContent = feCsvImportExport.messages.importing;
	}
	if (cancelBtn) {
		cancelBtn.style.display = 'inline-block';
	}

	// Cancel functionality
	if (cancelBtn) {
		const existingCancelHandler = cancelBtn._feCsvImportExportImportCancelHandler;
		if (existingCancelHandler) {
			cancelBtn.removeEventListener('click', existingCancelHandler);
			cancelBtn._feCsvImportExportImportCancelHandler = null;
		}

		const cancelHandler = function () {
			isImportCancelled = true;
			stopImportLogPolling({ abortRequest: true });
			sendImportCancelSignal();
			abortController.abort(); // Cancel the fetch request

			// Reset progress bar
			const cancelProgressContainer = document.querySelector(
				'.fe-csv-import-export-progress'
			);
			if (cancelProgressContainer) {
				const progressFill = progressContainer.querySelector('.progress-bar-fill');

				if (progressFill) {
					progressFill.style.width = '0%';
				}
				// Keep the processed numbers as they are for user reference
				// Don't reset: "3 / 10 rows processed (30%)" should remain
			}

			if (importBtn) {
				importBtn.disabled = false;
				importBtn.textContent =
					importBtn.dataset.originalText || feCsvImportExport.messages.startImport;
			}
			if (cancelBtn) {
				cancelBtn.style.display = 'none';
			}
		};

		cancelBtn._feCsvImportExportImportCancelHandler = cancelHandler;
		cancelBtn.addEventListener('click', cancelHandler, { once: true });
	}

	// Start with first chunk (original 1-stage approach)
	processImportChunk(
		0,
		0,
		0,
		0,
		file,
		postType,
		updateExisting,
		taxonomyFormat,
		dryRun,
		enableLogs,
		currentImportMethod,
		importBtn,
		cancelBtn,
		startTime,
		abortController
	);
}

function handleAjaxImport(e) {
	e.preventDefault();
	startAjaxImport('wp_compatible');
}

/**
 * Process import chunk
 *
 * @param {number}          startRow          Starting row
 * @param {number}          cumulativeCreated Cumulative created count
 * @param {number}          cumulativeUpdated Cumulative updated count
 * @param {number}          cumulativeErrors  Cumulative error count
 * @param {File}            file              Selected file
 * @param {string}          postType          Post type
 * @param {string}          updateExisting    Update existing flag
 * @param {string}          taxonomyFormat    Taxonomy format
 * @param {string}          dryRun            Dry run flag
 * @param {string}          enableLogs        Enable logs flag
 * @param {string}          importMethod      Import method
 * @param {HTMLElement}     importBtn         Import button element
 * @param {HTMLElement}     cancelBtn         Cancel button element
 * @param {number}          startTime         Start time
 * @param {AbortController} abortController   Abort controller for cancelling fetch
 */
function processImportChunk(
	startRow = 0,
	cumulativeCreated = 0,
	cumulativeUpdated = 0,
	cumulativeErrors = 0,
	file,
	postType,
	updateExisting,
	taxonomyFormat,
	dryRun,
	enableLogs,
	importMethod,
	importBtn,
	cancelBtn,
	startTime,
	abortController
) {
	if (isImportCancelled) {
		return;
	}

	FeCsvImportExportCore.feCsvImportExportLog(
		feCsvImportExport.messages.processingChunk + ' ' + startRow,
		'debug'
	);

	const formData = new FormData();
	formData.append('action', 'fe_csv_import_export_ajax_import');
	formData.append('nonce', feCsvImportExport.nonce);
	formData.append('import_session', importSession);

	// Optional: Pro pre-action re-auth token (sent only on first request).
	if (startRow === 0) {
		const reauthTokenEl = document.getElementById(
			'fe-csv-import-export-pro-reauth-token-import'
		);
		const reauthToken = reauthTokenEl ? reauthTokenEl.value : '';
		if (reauthToken) {
			formData.append('fe_csv_import_export_pro_reauth_token', reauthToken);
		}
		const execTokenEl = document.getElementById(
			'fe-csv-import-export-pro-exec-password-token-import'
		);
		const execToken = execTokenEl ? execTokenEl.value : '';
		if (execToken) {
			formData.append('fe_csv_import_export_pro_exec_password_token', execToken);
		}
	}

	// Only send file on first request (start_row = 0)
	if (startRow === 0) {
		formData.append('csv_file', file);
	}

	formData.append('post_type', postType);
	formData.append('update_existing', updateExisting);
	formData.append('taxonomy_format', taxonomyFormat);
	formData.append('dry_run', dryRun);
	formData.append('enable_logs', enableLogs);
	formData.append('import_method', importMethod || 'wp_compatible');
	formData.append('start_row', startRow);
	formData.append('cumulative_created', cumulativeCreated);
	formData.append('cumulative_updated', cumulativeUpdated);
	formData.append('cumulative_errors', cumulativeErrors);

	fetch(feCsvImportExport.ajaxUrl, {
		method: 'POST',
		body: formData,
		signal: abortController.signal,
	})
		.then(response => response.json())
		.then(data => {
			// Always show batch processing logs (both continuing and final batches)
			if (data.success) {
				// Update progress
				updateImportProgress(data, startTime);
				if (data.dry_run_diff) {
					mergeDryRunDiff(data.dry_run_diff);
				}
				if (enableLogs === '1') {
					pollImportLogs();
				}

				if (data.continue) {
					// Process next chunk
					processImportChunk(
						data.processed,
						data.cumulative_created,
						data.cumulative_updated,
						data.cumulative_errors,
						file,
						postType,
						updateExisting,
						taxonomyFormat,
						dryRun,
						enableLogs,
						importMethod,
						importBtn,
						cancelBtn,
						startTime,
						abortController
					);
				} else {
					stopImportLogPolling({ abortRequest: false });
					if (data.recent_logs && !window.feCsvImportExportLogsDisplayed) {
						try {
							displayImportLogs(data.recent_logs, data);
							window.feCsvImportExportLogsDisplayed = true;
						} catch (e) {
							console.error('Failed to display import logs:', e);
						}
					}
					renderDryRunDiff();
					completeAjaxImport(data, importBtn, cancelBtn);
				}
			} else {
				// Handle error. Server may return the message under `error`
				// (FE_CSV_Import_Export_Ajax_Util) or `data` (wp_send_json_error).
				const errorDetail =
					data.error ||
					(data.data && (data.data.message || data.data)) ||
					feCsvImportExport.messages.unknownError;
				addLogEntry(
					feCsvImportExport.messages.importError + ' ' + errorDetail,
					'error',
					'import'
				);
				stopImportLogPolling({ abortRequest: true });

				if (importBtn) {
					importBtn.disabled = false;
					importBtn.textContent = feCsvImportExport.messages.startImport;
				}
				if (cancelBtn) {
					cancelBtn.style.display = 'none';
				}
			}
		})
		.catch(error => {
			// Handle fetch errors including cancellation
			if (error.name === 'AbortError') {
				// This is expected when user cancels - don't show as error
				addLogEntry(feCsvImportExport.messages.importCancelledByUser, 'warning', 'import');
				stopImportLogPolling({ abortRequest: true });
				return;
			}

			// Handle other errors
			const errorMessage = error.message || 'Unknown error occurred';
			addLogEntry(
				feCsvImportExport.messages.importError + ' ' + errorMessage,
				'error',
				'import'
			);
			stopImportLogPolling({ abortRequest: true });

			if (importBtn) {
				importBtn.disabled = false;
				importBtn.textContent =
					importBtn.dataset.originalText || feCsvImportExport.messages.startImport;
			}
			if (cancelBtn) {
				cancelBtn.style.display = 'none';
			}
		});
}

/**
 * Update AJAX progress for import
 *
 * @param {Object} data      Progress data
 * @param {number} startTime Start time
 */
function updateImportProgress(data, startTime) {
	// Find progress elements in the new UI structure
	const progressContainer = document.querySelector('.fe-csv-import-export-progress');
	if (!progressContainer) {
		FeCsvImportExportCore.feCsvImportExportLog('Progress container not found');
		return;
	}

	const progressBar = progressContainer.querySelector('.progress-bar');
	const progressFill = progressContainer.querySelector('.progress-bar-fill');
	const progressStats = progressContainer.querySelector('.progress-stats');

	// Add processing state animation
	if (progressBar && data.status === 'processing') {
		progressBar.classList.add('processing');
		progressBar.classList.remove('completed');
	} else if (progressBar && data.status === 'completed') {
		progressBar.classList.remove('processing');
		progressBar.classList.add('completed');
	}

	// Update progress bar
	if (progressFill && data.progress !== undefined) {
		progressFill.style.width = data.progress + '%';
	}

	// Update stats
	if (progressStats && data.processed !== undefined && data.total !== undefined) {
		let percentage;
		if (data.progress !== undefined) {
			percentage = Math.round(Number(data.progress));
		} else if (data.total > 0) {
			percentage = Math.round((data.processed / data.total) * 100);
		} else {
			percentage = 0;
		}
		// Ensure startTime is valid, fallback to current time if needed
		const effectiveStartTime =
			startTime && typeof startTime === 'number' ? startTime : Date.now();
		const elapsedSeconds = Math.floor((Date.now() - effectiveStartTime) / 1000);
		const processedLabel = feCsvImportExport.messages.processedInfo || 'Processed';
		const rowsLabel = feCsvImportExport.messages.rowsLabel || 'rows';
		const secondsLabel = feCsvImportExport.messages.secondsLabel || 's';
		progressStats.textContent = `${percentage}% ${processedLabel} ${data.processed}/${data.total} ${rowsLabel} (${elapsedSeconds}${secondsLabel})`;
	}

	// Update tab counts in logs section - use global cumulative counters for accurate tracking
	const logCreatedEl = document.querySelector('.fe-csv-import-export-logs-area .created-count');
	const logUpdatedEl = document.querySelector('.fe-csv-import-export-logs-area .updated-count');
	const logErrorEl = document.querySelector('.fe-csv-import-export-logs-area .error-count');

	// Prefer cumulative counts from server response (avoids double counting on edge cases).
	if (data.cumulative_created !== undefined) {
		globalCumulativeCreated = Number(data.cumulative_created) || 0;
	} else if (data.created !== undefined) {
		globalCumulativeCreated += Number(data.created) || 0;
	}
	if (data.cumulative_updated !== undefined) {
		globalCumulativeUpdated = Number(data.cumulative_updated) || 0;
	} else if (data.updated !== undefined) {
		globalCumulativeUpdated += Number(data.updated) || 0;
	}
	if (data.cumulative_errors !== undefined) {
		globalCumulativeErrors = Number(data.cumulative_errors) || 0;
	} else if (data.errors !== undefined) {
		globalCumulativeErrors += Number(data.errors) || 0;
	}
	const processedCount = Number(data.processed) || 0;

	if (logCreatedEl) {
		logCreatedEl.textContent = globalCumulativeCreated;
	}
	if (logUpdatedEl) {
		logUpdatedEl.textContent = `${globalCumulativeUpdated} / ${processedCount}`;
	}
	if (logErrorEl) {
		logErrorEl.textContent = globalCumulativeErrors;
	}

	// Initialize tabs if not already done
	if (!window.feCsvImportExportLogTabsInitialized) {
		initializeLogTabs();
		window.feCsvImportExportLogTabsInitialized = true;
	}
}

/**
 * Complete AJAX import
 *
 * @param {Object}      data      Import results
 * @param {HTMLElement} importBtn Import button
 * @param {HTMLElement} cancelBtn Cancel button
 */
function completeAjaxImport(data, importBtn, cancelBtn) {
	// Check if this was a Dry Run
	const isDryRun = data.dry_run || false;

	// If the tabbed import log UI exists, completion/summary logs are rendered by displayImportLogs.
	const hasTabbedImportLogs = !!document.querySelector(
		'.fe-csv-import-export-logs-area .log-tab'
	);

	// Set progress bar to completed state
	const progressContainer = document.querySelector('.fe-csv-import-export-progress');
	if (progressContainer) {
		const progressBar = progressContainer.querySelector('.progress-bar');
		if (progressBar) {
			progressBar.classList.remove('processing');
			progressBar.classList.add('completed');
		}
	}

	// Add appropriate completion message
	if (!hasTabbedImportLogs) {
		if (isDryRun) {
			addLogEntry(
				'[Dry Run] ' + feCsvImportExport.messages.dryRunCompleted,
				'success',
				'import'
			);
		} else {
			addLogEntry(feCsvImportExport.messages.importCompleted, 'success', 'import');
		}
	}

	// Log final results - use cumulative values
	if (!hasTabbedImportLogs) {
		if (data.cumulative_created !== undefined) {
			const createdMessage = isDryRun
				? '[Dry Run] ' + feCsvImportExport.messages.dryRunCreated + ' '
				: (
						feCsvImportExport.messages.dryRunCreated ||
						feCsvImportExport.messages.createdInfo ||
						feCsvImportExport.messages.totalImported ||
						''
					).replace(/:\s*$/, '') + ' ';
			addLogEntry(createdMessage + data.cumulative_created, 'success', 'import');
		}
		if (data.cumulative_updated !== undefined) {
			const updatedMessage = isDryRun
				? '[Dry Run] ' + feCsvImportExport.messages.dryRunUpdated + ' '
				: feCsvImportExport.messages.totalUpdated + ' ';
			addLogEntry(updatedMessage + data.cumulative_updated, 'success', 'import');
		}
		if (data.cumulative_errors !== undefined) {
			const errorMessage = isDryRun
				? '[Dry Run] ' + feCsvImportExport.messages.dryRunErrors + ' '
				: feCsvImportExport.messages.totalErrors + ' ';
			addLogEntry(
				errorMessage + data.cumulative_errors,
				data.cumulative_errors > 0 ? 'warning' : 'success',
				'import'
			);
		}
	}

	// Reset buttons
	if (importBtn) {
		importBtn.disabled = false;
		importBtn.textContent =
			importBtn.dataset.originalText || feCsvImportExport.messages.startImport;
	}
	if (cancelBtn) {
		cancelBtn.style.display = 'none';
	}
}

/**
 * Merge dry run diff data from a chunk response into the accumulated state.
 *
 * @param {Object} diff Diff payload {rows, summary}.
 */
function mergeDryRunDiff(diff) {
	if (!diff || typeof diff !== 'object') {
		return;
	}

	if (diff.summary) {
		if (!dryRunDiffSummary) {
			dryRunDiffSummary = { changed: 0, unchanged: 0, created: 0, fields: {} };
		}
		dryRunDiffSummary.changed += Number(diff.summary.changed) || 0;
		dryRunDiffSummary.unchanged += Number(diff.summary.unchanged) || 0;
		dryRunDiffSummary.created += Number(diff.summary.created) || 0;
		const fields = diff.summary.fields || {};
		Object.keys(fields).forEach(name => {
			dryRunDiffSummary.fields[name] =
				(dryRunDiffSummary.fields[name] || 0) + (Number(fields[name]) || 0);
		});
	}

	const rows = Array.isArray(diff.rows) ? diff.rows : [];
	dryRunDiffTotal += rows.length;
	const limit = Number(feCsvImportExport.dryRunDiffRowLimit) || 100;
	if (dryRunDiffRows.length < limit) {
		dryRunDiffRows = dryRunDiffRows.concat(rows).slice(0, limit);
	}

	updateDiffTabCount();
}

/**
 * Update the diff tab counter with the number of changed rows.
 */
function updateDiffTabCount() {
	const countEl = document.querySelector('.fe-csv-import-export-logs-area .diff-count');
	if (countEl) {
		countEl.textContent = dryRunDiffSummary ? dryRunDiffSummary.changed : 0;
	}
}

/**
 * Reset the diff panel to its placeholder state.
 */
function resetDiffPanel() {
	const panel = document.querySelector('.log-panel[data-panel="diff"] .log-content');
	if (panel) {
		const placeholder =
			(feCsvImportExport.messages && feCsvImportExport.messages.diffPlaceholder) ||
			'Run a Dry Run to preview field changes.';
		panel.innerHTML = `<div class="log-entry log-info log-import"><span class="log-time">[00:00:00]</span><span class="log-message">${escapeHtml(
			placeholder
		)}</span></div>`;
	}
	updateDiffTabCount();
}

/**
 * Render the accumulated dry run diff into the Diff log panel.
 */
function renderDryRunDiff() {
	const panel = document.querySelector('.log-panel[data-panel="diff"] .log-content');
	if (!panel) {
		return;
	}

	const messages = feCsvImportExport.messages || {};

	const createEntry = (message, level = 'info') => {
		const timestamp = new Date().toLocaleTimeString();
		const parts = splitMetaAndTitle(message);
		return `<div class="log-entry log-${level} log-import"><span class="log-time">[${timestamp}]</span><span class="log-message"><span class="log-meta">${escapeHtml(
			parts.meta
		)}</span><span class="log-title">${escapeHtml(parts.title)}</span></span></div>`;
	};

	if (currentDryRun !== '1') {
		resetDiffPanel();
		return;
	}

	const prefixText = String(messages.dryRunPrefix || 'Dry Run');
	const rowLabelText = String(messages.rowLabel || 'Row');
	const truncateValue = value => {
		const text = String(value);
		return text.length > 120 ? text.substring(0, 120) + '…' : text;
	};
	const actionLabel = action =>
		String(
			action === 'create' ? messages.createAction || 'New' : messages.updateAction || 'Update'
		).replace(/[：:]\s*$/, '');

	let html = '';

	if (dryRunDiffSummary) {
		html += createEntry(
			`[${prefixText}:${messages.diffSummaryTitle || 'Diff summary'}]`,
			'info'
		);
		html += createEntry(
			`[${prefixText}]${messages.diffChangedRows || 'Rows with changes'}: ${dryRunDiffSummary.changed}`,
			dryRunDiffSummary.changed > 0 ? 'warning' : 'info'
		);
		html += createEntry(
			`[${prefixText}]${messages.diffUnchangedRows || 'Rows without changes'}: ${dryRunDiffSummary.unchanged}`,
			'info'
		);
		html += createEntry(
			`[${prefixText}]${messages.diffCreatedRows || 'New rows'}: ${dryRunDiffSummary.created}`,
			'info'
		);
		const fieldNames = Object.keys(dryRunDiffSummary.fields || {});
		if (fieldNames.length > 0) {
			const fieldText = fieldNames
				.map(name => `${name}: ${dryRunDiffSummary.fields[name]}`)
				.join(', ');
			html += createEntry(
				`[${prefixText}]${messages.diffFieldChanges || 'Field changes'}: ${fieldText}`,
				'info'
			);
		}
	}

	for (const row of dryRunDiffRows) {
		const title = truncateTitle(row.title || '');
		const metaText = `${prefixText}:${rowLabelText}${row.row}:${actionLabel(row.action)}`;
		const fields = row.fields && typeof row.fields === 'object' ? row.fields : {};
		const fieldNames = Object.keys(fields);
		if (fieldNames.length === 0) {
			html += createEntry(
				`[${metaText}]${title} - ${messages.diffNoFieldChanges || 'No changes'}`,
				row.action === 'create' ? 'success' : 'info'
			);
			continue;
		}
		html += createEntry(`[${metaText}]${title}`, 'update');
		for (const fieldName of fieldNames) {
			const fieldDiff = fields[fieldName] || {};
			const oldText =
				fieldDiff.old === null || fieldDiff.old === undefined
					? messages.diffNewValue || '(new)'
					: `"${truncateValue(fieldDiff.old)}"`;
			const newText =
				fieldDiff.new === null || fieldDiff.new === undefined || fieldDiff.new === ''
					? messages.diffClearedValue || '(cleared)'
					: `"${truncateValue(fieldDiff.new)}"`;
			html += createEntry(`${fieldName}: ${oldText} → ${newText}`, 'info');
		}
	}

	if (dryRunDiffTotal > dryRunDiffRows.length) {
		html += createEntry(
			`[${prefixText}]+${dryRunDiffTotal - dryRunDiffRows.length} ${
				messages.diffMoreRows || 'more rows'
			}`,
			'info'
		);
	}

	if (dryRunDiffTotal === 0) {
		html += createEntry(`[${prefixText}]${messages.diffNoRows || 'No diff data.'}`, 'info');
	}

	panel.innerHTML = html;

	// Notify listeners (e.g. Pro full diff CSV download).
	document.dispatchEvent(
		new CustomEvent('feCsvImportExportDryRunDiffReady', {
			detail: {
				session: importSession,
				summary: dryRunDiffSummary,
				rows: dryRunDiffTotal,
			},
		})
	);

	const diffTab = document.querySelector('.log-tab[data-tab="diff"]');
	if (diffTab) {
		diffTab.click();
	}
}

/**
 * Display import logs in tabs
 *
 * @param {Object} recentLogs    Recent logs by type.
 * @param {Object} [summaryData] Summary counts from the final response.
 */
function displayImportLogs(recentLogs, summaryData = {}) {
	const createdPanel = document.querySelector('.log-panel[data-panel="created"] .log-content');
	const updatedPanel = document.querySelector('.log-panel[data-panel="updated"] .log-content');
	const errorsPanel = document.querySelector('.log-panel[data-panel="errors"] .log-content');

	function sanitizeSummaryLabel(label) {
		return String(label || '').replace(/[：:]\s*$/, '');
	}

	function sanitizeActionLabel(label) {
		return String(label || '').replace(/[：:]\s*$/, '');
	}

	const dryRunPrefixText = feCsvImportExport.messages.dryRunPrefix || 'Test';
	const importPrefixText = feCsvImportExport.messages.importPrefix || 'Import';
	const rowLabelText = feCsvImportExport.messages.rowLabel || 'Row';
	const dryRunCompleteText = feCsvImportExport.messages.dryRunCompleted || 'Test completed!';
	const importCompleteText = feCsvImportExport.messages.importComplete || 'Import Complete!';
	const createdLabelText = sanitizeSummaryLabel(
		feCsvImportExport.messages.dryRunCreated || 'Created'
	);
	const updatedLabelText = sanitizeSummaryLabel(
		feCsvImportExport.messages.dryRunUpdated || 'Updated'
	);
	const errorsLabelText = sanitizeSummaryLabel(
		feCsvImportExport.messages.dryRunErrors || 'Errors'
	);

	// Clear all panels first
	if (createdPanel) {
		createdPanel.innerHTML = '';
	}
	if (updatedPanel) {
		updatedPanel.innerHTML = '';
	}
	if (errorsPanel) {
		errorsPanel.innerHTML = '';
	}

	// Add initial "Ready to start import..." message if no logs exist
	const hasAnyLogs =
		recentLogs.created?.items?.length > 0 ||
		recentLogs.updated?.items?.length > 0 ||
		recentLogs.errors?.items?.length > 0;

	if (!hasAnyLogs) {
		const readyMessage = feCsvImportExport.messages.readyToImport || 'Ready to start import...';
		if (createdPanel) {
			createdPanel.innerHTML = createLogEntry(readyMessage, 'info');
		}
		if (updatedPanel) {
			updatedPanel.innerHTML = createLogEntry(readyMessage, 'info');
		}
		if (errorsPanel) {
			errorsPanel.innerHTML = createLogEntry(readyMessage, 'info');
		}
		return;
	}

	// Determine dry run state from current import settings.
	const isDryRun = currentDryRun === '1';

	// Helper function to create log entry HTML
	function createLogEntry(message, level = 'success') {
		const timestamp = new Date().toLocaleTimeString();
		const className = `log-entry log-${level} log-import`;
		const parts = splitMetaAndTitle(message);
		const safeMeta = escapeHtml(parts.meta);
		const safeTitle = escapeHtml(parts.title);
		return `<div class="${className}"><span class="log-time">[${timestamp}]</span><span class="log-message"><span class="log-meta">${safeMeta}</span><span class="log-title">${safeTitle}</span></span></div>`;
	}

	// Get update checkbox state
	const updateExisting = document.querySelector(
		'input[name="fe_csv_import_export_import_update_existing"]'
	)?.checked;

	// Add start log to appropriate panel
	if (isDryRun) {
		const startMessage = `${dryRunPrefixText}:${feCsvImportExport.messages.startingImport || ''}`;

		if (updateExisting) {
			// When update is checked, put logs in updated panel
			if (updatedPanel) {
				updatedPanel.innerHTML = createLogEntry(startMessage, 'info');
			}
		} else if (createdPanel) {
			// When update is not checked, put logs in created panel
			createdPanel.innerHTML = createLogEntry(startMessage, 'info');
		}
	} else {
		const startMessage = `${importPrefixText}:${feCsvImportExport.messages.startingImport || ''}`;

		if (updateExisting) {
			if (updatedPanel) {
				updatedPanel.innerHTML = createLogEntry(startMessage, 'info');
			}
		} else if (createdPanel) {
			createdPanel.innerHTML = createLogEntry(startMessage, 'info');
		}
	}

	// Render created logs
	if (createdPanel && recentLogs.created && recentLogs.created.items) {
		const createdLogs = recentLogs.created.items
			.map(log => {
				const prefixText = isDryRun ? dryRunPrefixText : importPrefixText;
				const truncatedTitle = truncateTitle(log.title);
				const metaText = `${prefixText}:${rowLabelText}${log.row}:${sanitizeActionLabel(
					feCsvImportExport.messages.createAction
				)}`;
				const message = `[${metaText}]${truncatedTitle}`;
				return createLogEntry(message, 'success');
			})
			.join('');

		// Append to existing content
		createdPanel.innerHTML += createdLogs;
	}

	// Render updated logs
	if (updatedPanel && recentLogs.updated && recentLogs.updated.items) {
		const updatedLogs = recentLogs.updated.items
			.map(log => {
				const prefixText = isDryRun ? dryRunPrefixText : importPrefixText;
				const truncatedTitle = truncateTitle(log.title);
				const metaText = `${prefixText}:${rowLabelText}${log.row}:${sanitizeActionLabel(
					feCsvImportExport.messages.updateAction
				)}`;
				const message = `[${metaText}]${truncatedTitle}`;
				return createLogEntry(message, 'update');
			})
			.join('');

		// Append to existing content
		updatedPanel.innerHTML += updatedLogs;
	}

	// Render error logs with "other X items" indicator
	if (errorsPanel && recentLogs.errors) {
		const items = recentLogs.errors.items || [];
		const total = recentLogs.errors.total || 0;
		const otherCount = total - items.length;

		const errorLogs = items
			.map(log => {
				const prefixText = isDryRun ? dryRunPrefixText : importPrefixText;
				const truncatedTitle = truncateTitle(log.title);
				const metaText = `${prefixText}:${rowLabelText}${log.row}:${sanitizeActionLabel(
					feCsvImportExport.messages.errorAction
				)}`;
				const message = `[${metaText}]${truncatedTitle}-${log.details}`;
				return createLogEntry(message, 'error');
			})
			.join('');

		errorsPanel.innerHTML = errorLogs;

		if (otherCount > 0) {
			const prefixText = isDryRun ? dryRunPrefixText : importPrefixText;
			const metaText = `${prefixText}:+${otherCount}more errors`;
			const message = `[${metaText}]`;
			errorsPanel.innerHTML += createLogEntry(message, 'error');
		}
	}

	// Add completion log and summary to appropriate panel
	const summaryPrefix = isDryRun ? `${dryRunPrefixText}:` : `${importPrefixText}:`;
	const createdTotal = Number(summaryData.cumulative_created ?? recentLogs.created?.total ?? 0);
	const updatedTotal = Number(summaryData.cumulative_updated ?? recentLogs.updated?.total ?? 0);
	const errorsTotal = Number(summaryData.cumulative_errors ?? recentLogs.errors?.total ?? 0);
	const processedTotal = Number(summaryData.processed ?? 0);

	// Add completion message
	const completeMessage = isDryRun
		? `${summaryPrefix}${dryRunCompleteText}`
		: `${summaryPrefix}${importCompleteText}`;

	if (updateExisting) {
		if (updatedPanel) {
			updatedPanel.innerHTML += createLogEntry(completeMessage, 'info');
		}
	} else if (createdPanel) {
		createdPanel.innerHTML += createLogEntry(completeMessage, 'info');
	}

	// Add summary logs to respective panels
	if (createdTotal > 0) {
		const createdSummary = `${summaryPrefix}${createdLabelText} ${createdTotal}`;
		if (createdPanel) {
			createdPanel.innerHTML += createLogEntry(createdSummary, 'info');
		}
	}

	if (updatedTotal > 0) {
		const updatedSummary = `${summaryPrefix}${updatedLabelText} ${updatedTotal} / ${processedTotal}`;
		if (updatedPanel) {
			updatedPanel.innerHTML += createLogEntry(updatedSummary, 'info');
		}
	}

	if (errorsTotal > 0) {
		const errorSummary = `${summaryPrefix}${errorsLabelText} ${errorsTotal}`;
		if (errorsPanel) {
			errorsPanel.innerHTML += createLogEntry(
				errorSummary,
				errorsTotal > 0 ? 'warning' : 'info'
			);
		}
	}
}

/**
 * Initialize log tabs functionality
 */
function initializeLogTabs() {
	const tabs = document.querySelectorAll('.fe-csv-import-export-logs-area .log-tab');
	const panels = document.querySelectorAll('.fe-csv-import-export-logs-area .log-panel');

	// Function to set active tab
	function setActiveTab(targetTab) {
		// Remove active class from all tabs and panels
		tabs.forEach(tab => tab.classList.remove('active'));
		panels.forEach(panel => panel.classList.remove('active'));

		// Add active class to target tab and corresponding panel
		targetTab.classList.add('active');
		const targetPanelKey = targetTab.dataset.tab;
		const targetPanel = document.querySelector(`.log-panel[data-panel="${targetPanelKey}"]`);
		if (targetPanel) {
			targetPanel.classList.add('active');
		}
	}

	// Set default active tab based on update checkbox state
	const updateExisting = document.querySelector(
		'input[name="fe_csv_import_export_import_update_existing"]'
	)?.checked;
	const defaultTab = document.querySelector(
		updateExisting ? '.log-tab[data-tab="updated"]' : '.log-tab[data-tab="created"]'
	);
	if (defaultTab) {
		setActiveTab(defaultTab);
	}

	// Add click event listeners to tabs
	tabs.forEach(tab => {
		tab.addEventListener('click', () => {
			setActiveTab(tab);
		});
	});

	// Add change listener to update checkbox to switch default tab
	const updateCheckbox = document.querySelector(
		'input[name="fe_csv_import_export_import_update_existing"]'
	);
	if (updateCheckbox) {
		updateCheckbox.addEventListener('change', () => {
			const newDefaultTab = document.querySelector(
				updateCheckbox.checked
					? '.log-tab[data-tab="updated"]'
					: '.log-tab[data-tab="created"]'
			);
			if (newDefaultTab) {
				setActiveTab(newDefaultTab);
			}
		});
	}
}

// Export for use in main script
window.FeCsvImportExportImport = {
	initUpdateExistingPersistence,
	initFileUpload,
	handleFileSelect,
	handleAjaxImport,
	updateImportProgress,
	completeAjaxImport,
};
