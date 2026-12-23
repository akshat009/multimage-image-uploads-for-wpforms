/**
 * Multimage – frontend (Interactivity API store "miuwpf").
 *
 * Each field is an interactive region: the server prints the markup and the
 * data-wp-* directives, this store reacts to them. Images upload one request
 * each to admin-ajax as soon as they are picked; the returned tokens go into
 * hidden inputs, so the field works with WPForms AJAX submission on or off.
 *
 * Extensions hook in through WordPress' classic wp.hooks (so their scripts
 * need no knowledge of this store):
 * - filter miuwpf.buttons     ( [], ctx )               extra picker buttons
 * - filter miuwpf.prepareFile ( Promise<File>, file, ctx ) e.g. resize first
 * - filter miuwpf.uploader    ( defaultUploader, ctx )  e.g. chunked upload
 * - action miuwpf.progress    ( item, percent )         progress updates
 */
import {
	store,
	getContext,
	getElement,
	getConfig,
	withSyncEvent,
} from '@wordpress/interactivity';

let nextId = 0;

// wp.hooks is a classic script; read it lazily so load order never matters.
function hooks() {
	return window.wp && window.wp.hooks ? window.wp.hooks : null;
}

function applyFilters( name, value, ...args ) {
	const h = hooks();
	return h ? h.applyFilters( name, value, ...args ) : value;
}

function doAction( name, ...args ) {
	const h = hooks();
	if ( h ) {
		h.doAction( name, ...args );
	}
}

function hasFilter( name ) {
	const h = hooks();
	return !! h && h.hasFilter( name );
}

// Named formatMessage, not sprintf: it only swaps the first %d/%s, so the
// @wordpress/valid-sprintf lint rule (meant for wp.i18n.sprintf) must not apply.
function formatMessage( str, val ) {
	return str.replace( /%[ds]/, val );
}

function isFileDrag( dataTransfer ) {
	return (
		!! dataTransfer &&
		Array.prototype.indexOf.call( dataTransfer.types || [], 'Files' ) !== -1
	);
}

function findItem( ctx, id ) {
	return ctx.items.find( ( item ) => item.id === id );
}

function removeItem( ctx, id ) {
	const index = ctx.items.findIndex( ( item ) => item.id === id );
	if ( index !== -1 ) {
		ctx.items.splice( index, 1 );
	}
}

// Last error wins; each one hides itself after 5 s unless a newer one replaced it.
function showError( ctx, message ) {
	ctx.errorSeq += 1;
	const seq = ctx.errorSeq;
	ctx.error = message;
	setTimeout( () => {
		if ( ctx.errorSeq === seq ) {
			ctx.error = '';
		}
	}, 5000 );
}

/**
 * The context object every hook receives.
 *
 * @param {Object}      ctx     Field context.
 * @param {HTMLElement} element The field's wrapper element.
 * @param {Object|null} item    The image being processed, if any.
 * @return {Object} Hook context.
 */
function hookContext( ctx, element, item = null ) {
	const config = getConfig( 'miuwpf' );
	return {
		element,
		item,
		settings: {
			name: ctx.name,
			max: ctx.max,
			maxSize: ctx.maxSize,
			exts: ctx.exts.slice(),
		},
		ajaxUrl: config.ajaxUrl,
		nonce: config.nonce,
		i18n: config.i18n,
		progress: () => {},
	};
}

/**
 * Today's upload: one POST to admin-ajax. Replaceable via miuwpf.uploader.
 *
 * @param {File}   file Image to upload.
 * @param {Object} ctx  Hook context.
 * @return {Promise<{token: string}>} Resolves with the token, rejects with an Error to show.
 */
function defaultUploader( file, ctx ) {
	const fd = new FormData();
	fd.append( 'action', 'miuwpf_upload' );
	fd.append( 'nonce', ctx.nonce );
	fd.append( 'file', file, file.name || 'image' );

	return window
		.fetch( ctx.ajaxUrl, {
			method: 'POST',
			body: fd,
			credentials: 'same-origin',
		} )
		.then( ( response ) => response.json() )
		.catch( () => {
			throw new Error( ctx.i18n.network );
		} )
		.then( ( res ) => {
			if ( res && res.success && res.data && res.data.token ) {
				return { token: res.data.token };
			}
			throw new Error(
				( res && res.data && res.data.message ) || ctx.i18n.uploadFailed
			);
		} );
}

// Keep only well-formed extra buttons; capture is the HTML attribute value.
function sanitizeButtons( buttons ) {
	if ( ! Array.isArray( buttons ) ) {
		return [];
	}
	return buttons
		.filter( ( b ) => b && typeof b.label === 'string' && b.label !== '' )
		.map( ( b, i ) => ( {
			id: `button-${ i }`,
			label: b.label,
			capture: [ 'user', 'environment' ].includes( b.capture )
				? b.capture
				: '',
		} ) );
}

const { actions } = store( 'miuwpf', {
	actions: {
		// Sync: opening a file picker needs the click's user activation.
		openPicker: withSyncEvent( () => {
			const { ref } = getElement();
			const { button } = getContext();
			const input = ref
				.closest( '.miuwpf-wrap' )
				.querySelector( '.miuwpf-input' );

			// Every button sets or clears capture before opening, so a camera
			// button never leaks into the plain "browse" one, and the attribute
			// is never removed while a (mobile) picker may still be reading it.
			if ( button && button.capture ) {
				input.setAttribute( 'capture', button.capture );
			} else {
				input.removeAttribute( 'capture' );
			}
			input.click();
		} ),

		// Sync: read the files and reset the input before the event is gone.
		selectFiles: withSyncEvent( ( event ) => {
			const files = Array.from( event.target.files || [] );
			event.target.value = '';
			actions.addFiles( files );
		} ),

		addFiles( files ) {
			const ctx = getContext();
			const { ref } = getElement();
			const { i18n } = getConfig( 'miuwpf' );
			// With a prepareFile filter (e.g. resizing) the size is checked after it runs.
			const checkSizeNow = ! hasFilter( 'miuwpf.prepareFile' );

			ctx.error = '';

			files.forEach( ( file ) => {
				if ( ctx.items.length >= ctx.max ) {
					showError( ctx, formatMessage( i18n.maxFiles, ctx.max ) );
					return;
				}

				const ext = (
					file.name.split( '.' ).pop() || ''
				).toLowerCase();

				if (
					file.type.indexOf( 'image/' ) !== 0 ||
					ctx.exts.indexOf( ext ) === -1
				) {
					showError( ctx, formatMessage( i18n.badType, file.name ) );
					return;
				}

				if ( checkSizeNow && file.size > ctx.maxSize ) {
					showError( ctx, formatMessage( i18n.tooLarge, file.name ) );
					return;
				}

				nextId += 1;
				const id = `miuwpf-${ nextId }`;
				ctx.items.push( {
					id,
					name: file.name,
					token: '',
					loading: true,
					status: i18n.uploading,
					progress: 0,
				} );

				// Not awaited: all picked images upload in parallel.
				actions.upload( file, id, ref.closest( '.miuwpf-wrap' ) );
			} );
		},

		// Generator = async action that keeps the field's context between yields.
		*upload( file, id, element ) {
			const ctx = getContext();
			const hookCtx = hookContext( ctx, element, findItem( ctx, id ) );

			hookCtx.progress = ( percent ) => {
				const item = findItem( ctx, id );
				if ( item ) {
					item.progress = percent;
					doAction( 'miuwpf.progress', item, percent );
				}
			};

			try {
				hookCtx.progress( 0 );

				const prepared = yield applyFilters(
					'miuwpf.prepareFile',
					Promise.resolve( file ),
					file,
					hookCtx
				);

				if ( ! findItem( ctx, id ) ) {
					return; // Removed while preparing.
				}

				if ( prepared.size > ctx.maxSize ) {
					throw new Error(
						formatMessage( hookCtx.i18n.tooLarge, file.name )
					);
				}

				const uploader = applyFilters(
					'miuwpf.uploader',
					defaultUploader,
					hookCtx
				);
				const result = yield uploader( prepared, hookCtx );
				const item = findItem( ctx, id );

				// Removed while uploading: drop the token so it is never submitted.
				if ( ! item ) {
					return;
				}
				if ( ! result || ! result.token ) {
					throw new Error( hookCtx.i18n.uploadFailed );
				}

				item.token = String( result.token );
				item.loading = false;
				item.status = '';
				hookCtx.progress( 100 );
			} catch ( error ) {
				removeItem( ctx, id );
				showError(
					ctx,
					( error && error.message ) || hookCtx.i18n.uploadFailed
				);
			}
		},

		remove() {
			const ctx = getContext();
			removeItem( ctx, ctx.item.id );
		},

		// Drag handlers are sync: dataTransfer is only readable during the event.
		dragEnter: withSyncEvent( ( event ) => {
			if ( ! isFileDrag( event.dataTransfer ) ) {
				return;
			}
			event.preventDefault();
			const ctx = getContext();
			// Counts nested enter/leave pairs so the highlight doesn't flicker
			// as the drag moves across the button, hint, and list children.
			ctx.dragDepth += 1;
			ctx.isDragOver = true;
		} ),

		dragOver: withSyncEvent( ( event ) => {
			if ( ! isFileDrag( event.dataTransfer ) ) {
				return;
			}
			event.preventDefault();
			event.dataTransfer.dropEffect = 'copy';
		} ),

		dragLeave: withSyncEvent( ( event ) => {
			if ( ! isFileDrag( event.dataTransfer ) ) {
				return;
			}
			const ctx = getContext();
			ctx.dragDepth = Math.max( 0, ctx.dragDepth - 1 );
			if ( ctx.dragDepth === 0 ) {
				ctx.isDragOver = false;
			}
		} ),

		drop: withSyncEvent( ( event ) => {
			if ( ! isFileDrag( event.dataTransfer ) ) {
				return;
			}
			event.preventDefault();
			const ctx = getContext();
			ctx.dragDepth = 0;
			ctx.isDragOver = false;
			actions.addFiles( Array.from( event.dataTransfer.files ) );
		} ),
	},

	callbacks: {
		init() {
			const ctx = getContext();
			const { ref } = getElement();
			const data = ref.dataset;

			// Settings come from the data-* attributes, the same ones the
			// miuwpf_field_display_attrs PHP filter can change.
			ctx.name = data.name || '';
			ctx.max = parseInt( data.max, 10 ) || 5;
			ctx.maxSize = parseInt( data.size, 10 ) || 5242880;
			ctx.exts = ( data.exts || '' ).toLowerCase().split( ',' );
			ctx.buttons = sanitizeButtons(
				applyFilters( 'miuwpf.buttons', [], hookContext( ctx, ref ) )
			);

			// Unwrap JCF-style fake UI if a theme wrapped our input.
			// Such libraries init on DOM-ready, possibly after this script,
			// so check now, on ready, on load, and once more after a delay.
			const input = ref.querySelector( '.miuwpf-input' );
			const unjcf = () => {
				const wrapper = input && input.closest( '.jcf-file' );
				if ( wrapper ) {
					wrapper.parentNode.insertBefore( input, wrapper );
					wrapper.remove();
					input.className = 'miuwpf-input jcf-ignore';
					input.hidden = true;
					input.removeAttribute( 'style' );
				}
			};
			unjcf();
			document.addEventListener( 'DOMContentLoaded', unjcf );
			window.addEventListener( 'load', unjcf );
			setTimeout( unjcf, 800 );
		},
	},
} );
