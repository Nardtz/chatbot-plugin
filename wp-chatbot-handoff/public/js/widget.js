( function () {
	const settings = window.WPCHWidget || {};
	const apiRoot = settings.root || '';
	const nonce = settings.nonce || '';
	const storageKey = 'wpch_conversation_uuid';
	const pollInterval = 4000;
	const isMobile = !! settings.isMobile;

	const state = {
		conversation: null,
		uuid: null,
		messages: [],
		open: false,
		sending: false,
		loading: false,
	};

	let pollHandle = null;
	let container;
	let messagesContainer;
	let toggleButton;
	let form;
	let input;

	document.addEventListener( 'DOMContentLoaded', init );

	function init() {
		if ( isMobile ) {
			buildVoiceWidget();
			return;
		}

		if ( ! apiRoot ) {
			return;
		}

		buildTextWidget();
		state.uuid = loadConversationId();

		if ( state.uuid ) {
			fetchMessages();
		}

		startPolling();
	}

	function buildTextWidget() {
		container = document.createElement( 'div' );
		container.className = 'wpch-widget-container wpch-closed';

		toggleButton = document.createElement( 'button' );
		toggleButton.type = 'button';
		toggleButton.className = 'wpch-widget-toggle';
		toggleButton.textContent = settings.labelOpen || 'Chat with us';
		toggleButton.addEventListener( 'click', toggleWidget );

		const windowEl = document.createElement( 'div' );
		windowEl.className = 'wpch-widget-window';

		const header = document.createElement( 'div' );
		header.className = 'wpch-widget-header';
		header.innerHTML = `
			<span>${ escapeHtml( settings.headerText || 'Need help? Start a conversation.' ) }</span>
			<button type="button" class="wpch-widget-close">×</button>
		`;

		header.querySelector( '.wpch-widget-close' ).addEventListener( 'click', closeWidget );

		messagesContainer = document.createElement( 'div' );
		messagesContainer.className = 'wpch-widget-messages';
		messagesContainer.innerHTML = `<div class="wpch-widget-empty">${ escapeHtml( settings.emptyState || 'Say hello to begin the chat.' ) }</div>`;

		form = document.createElement( 'form' );
		form.className = 'wpch-widget-form';
		form.innerHTML = `
			<label class="screen-reader-text" for="wpch-widget-input">${ escapeHtml( settings.inputLabel || 'Type your message' ) }</label>
			<input id="wpch-widget-input" type="text" autocomplete="off" placeholder="${ escapeHtml( settings.placeholder || 'Type your message…' ) }" />
			<button type="submit">${ escapeHtml( settings.sendLabel || 'Send' ) }</button>
		`;

		input = form.querySelector( 'input' );
		form.addEventListener( 'submit', handleSubmit );

		windowEl.appendChild( header );
		windowEl.appendChild( messagesContainer );
		windowEl.appendChild( form );

		container.appendChild( toggleButton );
		container.appendChild( windowEl );

		document.body.appendChild( container );
	}

	function buildVoiceWidget() {
		container = document.createElement( 'div' );
		container.className = 'wpch-widget-container wpch-voice';

		const voiceButton = document.createElement( 'button' );
		voiceButton.type = 'button';
		voiceButton.className = 'wpch-voice-button';
		voiceButton.textContent = settings.voiceCtaLabel || 'Speak to our assistant';
		voiceButton.addEventListener( 'click', () => {
			if ( settings.voiceCtaUrl ) {
				window.location.href = settings.voiceCtaUrl;
				return;
			}

			alert( settings.voiceUnavailableMessage || 'Voice chat is available in our mobile app.' );
		} );

		container.appendChild( voiceButton );

		document.body.appendChild( container );
	}

	function toggleWidget() {
		state.open = ! state.open;
		container.classList.toggle( 'wpch-open', state.open );
		container.classList.toggle( 'wpch-closed', ! state.open );

		if ( state.open && input ) {
			input.focus();
		}
	}

	function closeWidget() {
		state.open = false;
		container.classList.remove( 'wpch-open' );
		container.classList.add( 'wpch-closed' );
	}

	function handleSubmit( event ) {
		event.preventDefault();

		if ( state.sending ) {
			return;
		}

		const message = ( input.value || '' ).trim();

		if ( ! message ) {
			return;
		}

		input.value = '';
		appendLocalMessage( 'visitor', message );
		sendMessage( message );
	}

	function appendLocalMessage( sender, message ) {
		state.messages.push( {
			id: Date.now(),
			sender,
			message,
			created_at: new Date().toISOString(),
		} );
		renderMessages();
	}

	function ensureConversation() {
		if ( state.uuid ) {
			return Promise.resolve( state.uuid );
		}

		return fetch( `${ apiRoot }/conversations`, {
			method: 'POST',
			headers: buildHeaders(),
			credentials: 'same-origin',
		} )
			.then( handleResponse )
			.then( ( response ) => {
				if ( response && response.conversation ) {
					state.uuid = response.conversation.uuid;
					saveConversationId( state.uuid );
				}
				return state.uuid;
			} );
	}

	function sendMessage( message ) {
		state.sending = true;

		ensureConversation()
			.then( ( uuid ) => {
				if ( ! uuid ) {
					throw new Error( 'Conversation not initialized.' );
				}
				return fetch( `${ apiRoot }/conversations/${ uuid }/messages`, {
					method: 'POST',
					headers: buildHeaders(),
					credentials: 'same-origin',
					body: JSON.stringify( {
						sender: 'visitor',
						message,
					} ),
				} );
			} )
			.then( handleResponse )
			.then( () => fetchMessages() )
			.catch( () => {
				// Surface a simple error message inline.
				addSystemMessage( settings.errorSending || 'Message failed to send. Please try again.' );
			} )
			.finally( () => {
				state.sending = false;
			} );
	}

	function fetchMessages() {
		if ( ! state.uuid ) {
			return;
		}

		state.loading = true;

		fetch( `${ apiRoot }/conversations/${ state.uuid }/messages`, {
			method: 'GET',
			credentials: 'same-origin',
			headers: buildHeaders(),
		} )
			.then( handleResponse )
			.then( ( response ) => {
				if ( ! response ) {
					return;
				}
				state.conversation = response.conversation;
				state.messages = response.messages || [];
				renderMessages();
			} )
			.catch( ( error ) => {
				if ( error && error.status === 404 ) {
					state.uuid = null;
					saveConversationId( '' );
				}
			} )
			.finally( () => {
				state.loading = false;
			} );
	}

	function renderMessages() {
		if ( ! messagesContainer ) {
			return;
		}

		if ( ! state.messages.length ) {
			messagesContainer.innerHTML = `<div class="wpch-widget-empty">${ escapeHtml( settings.emptyState || 'Say hello to begin the chat.' ) }</div>`;
			return;
		}

		const markup = state.messages
			.map( ( message ) => {
				const classes = [ 'wpch-widget-message', `from-${ message.sender }` ];
				const label = labelForSender( message.sender );
				const body = escapeHtml( message.message || '' ).replace( /\n/g, '<br />' );
				return `
					<div class="${ classes.join( ' ' ) }">
						<div class="wpch-widget-meta">
							<span class="wpch-widget-sender">${ escapeHtml( label ) }</span>
							<span class="wpch-widget-time">${ escapeHtml( formatTime( message.created_at ) ) }</span>
						</div>
						<div class="wpch-widget-body">${ body }</div>
					</div>
				`;
			} )
			.join( '' );

		messagesContainer.innerHTML = markup;
		messagesContainer.scrollTop = messagesContainer.scrollHeight;
	}

	function addSystemMessage( text ) {
		state.messages.push( {
			id: `sys-${ Date.now() }`,
			sender: 'system',
			message: text,
			created_at: new Date().toISOString(),
		} );
		renderMessages();
	}

	function startPolling() {
		stopPolling();
		pollHandle = window.setInterval( () => {
			if ( state.uuid ) {
				fetchMessages();
			}
		}, pollInterval );
	}

	function stopPolling() {
		if ( pollHandle ) {
			window.clearInterval( pollHandle );
		}
	}

	function buildHeaders() {
		const headers = {
			'Content-Type': 'application/json',
		};

		if ( nonce ) {
			headers['X-WP-Nonce'] = nonce;
		}

		return headers;
	}

	function handleResponse( response ) {
		const contentType = response.headers ? response.headers.get( 'content-type' ) || '' : '';

		if ( ! response.ok ) {
			return response
				.text()
				.then( ( text ) => {
					let payload = {};
					try {
						payload = text ? JSON.parse( text ) : {};
					} catch ( e ) {
						payload = { message: text };
					}
					const error = new Error( payload.message || response.statusText || 'Request failed' );
					error.status = response.status;
					error.payload = payload;
					throw error;
				} );
		}

		if ( contentType.includes( 'application/json' ) ) {
			return response.json();
		}

		return Promise.resolve( null );
	}

	function saveConversationId( uuid ) {
		try {
			localStorage.setItem( storageKey, uuid );
		} catch ( error ) {
			// Ignore storage errors (private mode etc.).
		}
	}

	function loadConversationId() {
		try {
			return localStorage.getItem( storageKey );
		} catch ( error ) {
			return null;
		}
	}

	function escapeHtml( value ) {
		const div = document.createElement( 'div' );
		div.textContent = value || '';
		return div.innerHTML;
	}

	function labelForSender( sender ) {
		switch ( sender ) {
			case 'agent':
			case 'admin':
			case 'human':
				return settings.agentLabel || 'Agent';
			case 'assistant':
				return settings.botLabel || 'Support Bot';
			case 'system':
				return settings.systemLabel || 'System';
			default:
				return settings.visitorLabel || 'You';
		}
	}

	function formatTime( dateString ) {
		if ( ! dateString ) {
			return '';
		}
		try {
			const date = new Date( dateString.replace( ' ', 'T' ) );
			return date.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
		} catch ( error ) {
			return dateString;
		}
	}

	window.addEventListener( 'beforeunload', stopPolling );
} )();
