( function ( wp ) {
	if ( ! wp || ! wp.apiFetch ) {
		return;
	}

	const { apiFetch } = wp;

	document.addEventListener( 'DOMContentLoaded', init );

	function init() {
		const root = document.getElementById( 'wpch-admin-app' );

		if ( ! root ) {
			return;
		}

			const pollInterval = ( window.WPCHAdmin && parseInt( WPCHAdmin.pollInterval, 10 ) ) || parseInt( root.dataset.poll || '5000', 10 );
			const state = {
				conversations: [],
				activeConversation: null,
				messages: [],
				loadingMessages: false,
				sending: false,
				error: '',
				draft: '',
				shouldFocusInput: false,
			};
		let pollHandle = null;
		let conversationHandle = null;

			function render() {
				const conversationItems = state.conversations
				.map( ( convo ) => {
					const isActive = state.activeConversation && convo.uuid === state.activeConversation.uuid;
					const name = convo.visitor_name || '(Visitor)';
					const preview = convo.status === 'pending_handoff' ? 'Needs human' : convo.status;
					return `
						<li class="wpch-admin-convo-item${ isActive ? ' is-active' : '' }" data-wpch-convo="${ convo.uuid }">
							<strong>${ escapeHtml( name ) }</strong>
							<span class="wpch-admin-convo-meta">${ escapeHtml( preview || '' ) }</span>
							<span class="wpch-admin-convo-time">${ escapeHtml( formatDate( convo.updated_at ) ) }</span>
						</li>
					`;
				} )
				.join( '' );

			const messageItems = state.messages
				.map( ( message ) => {
					const classes = [ 'wpch-admin-message', `from-${ message.sender }` ];
					const body = escapeHtml( message.message || '' ).replace( /\n/g, '<br />' );
					return `
						<div class="${ classes.join( ' ' ) }">
							<div class="wpch-admin-message-meta">
								<span class="wpch-admin-message-sender">${ escapeHtml( labelForSender( message.sender ) ) }</span>
								<span class="wpch-admin-message-time">${ escapeHtml( formatDate( message.created_at ) ) }</span>
							</div>
							<div class="wpch-admin-message-body">${ body }</div>
						</div>
					`;
				} )
				.join( '' );

			const conversationEmpty = state.conversations.length === 0 ? '<p class="wpch-admin-empty">No conversations yet.</p>' : '';
			const threadEmpty = ! state.activeConversation ? '<div class="wpch-admin-thread-empty">Select a conversation to view messages.</div>' : '';
			const errorNotice = state.error ? `<div class="notice notice-error"><p>${ escapeHtml( state.error ) }</p></div>` : '';

			root.innerHTML = `
				<div class="wpch-admin-layout">
					<aside class="wpch-admin-sidebar">
						<h2>${ escHtml__( 'Conversations' ) }</h2>
						<ul class="wpch-admin-convo-list">${ conversationItems || conversationEmpty }</ul>
					</aside>
					<section class="wpch-admin-thread">
						${ errorNotice }
						${ threadEmpty }
						<div class="wpch-admin-thread-body ${ state.loadingMessages ? 'is-loading' : '' }">
							${ messageItems }
						</div>
						${ state.activeConversation ? renderReplyForm() : '' }
					</section>
				</div>
			`;

			root.querySelectorAll( '[data-wpch-convo]' ).forEach( ( item ) => {
				item.addEventListener( 'click', () => {
					const uuid = item.getAttribute( 'data-wpch-convo' );
					setActiveConversation( uuid );
				} );
			} );

				const form = root.querySelector( '#wpch-admin-reply-form' );
				if ( form ) {
					form.addEventListener( 'submit', ( event ) => {
						event.preventDefault();
						sendMessage( form );
					} );

					const textarea = form.querySelector( 'textarea[name="message"]' );
					if ( textarea ) {
						textarea.value = state.draft;
						textarea.addEventListener( 'input', () => {
							state.draft = textarea.value;
						} );

						if ( ! state.sending ) {
							textarea.removeAttribute( 'disabled' );
						}

						if ( state.shouldFocusInput && ! state.sending ) {
							textarea.focus();
							const len = textarea.value.length;
							textarea.setSelectionRange( len, len );
							state.shouldFocusInput = false;
						}
					}
				}
			}

		function renderReplyForm() {
			const disabledAttr = state.sending ? 'disabled' : '';
			return `
				<form id="wpch-admin-reply-form" class="wpch-admin-reply">
					<label class="screen-reader-text" for="wpch-admin-reply-text">${ escHtml__( 'Reply' ) }</label>
					<textarea id="wpch-admin-reply-text" name="message" rows="3" placeholder="${ escHtml__( 'Type your message…' ) }" ${ disabledAttr }></textarea>
					<button type="submit" class="button button-primary" ${ disabledAttr }>${ state.sending ? escHtml__( 'Sending…' ) : escHtml__( 'Send' ) }</button>
				</form>
			`;
		}

			function setActiveConversation( uuid ) {
				const conversation = state.conversations.find( ( item ) => item.uuid === uuid );
				if ( ! conversation ) {
					return;
				}
				state.activeConversation = conversation;
				state.messages = [];
				state.draft = '';
				render();
				fetchMessages( uuid, { showLoader: true } );
			}

			function fetchConversations() {
				apiFetch( { path: '/wpch/v1/conversations' } )
					.then( ( response ) => {
						state.conversations = response.conversations || [];
						if ( state.activeConversation ) {
							const stillExists = state.conversations.find( ( item ) => item.uuid === state.activeConversation.uuid );
							if ( ! stillExists ) {
								state.activeConversation = null;
								state.messages = [];
							}
						}
						render();
					} )
					.catch( handleError );
			}

			function fetchMessages( uuid, options = {} ) {
				if ( ! uuid ) {
					return;
				}

				const showLoader = options.showLoader === true;
				if ( showLoader ) {
					state.loadingMessages = true;
					render();
				}

				const hadFocus = document.activeElement && document.activeElement.id === 'wpch-admin-reply-text';
				state.shouldFocusInput = hadFocus;

				apiFetch( { path: `/wpch/v1/conversations/${ uuid }/messages` } )
					.then( ( response ) => {
						state.messages = response.messages || [];
						state.activeConversation = response.conversation || state.activeConversation;
					})
					.catch( handleError )
					.finally( () => {
						if ( showLoader ) {
							state.loadingMessages = false;
						}
						render();
					} );
			}

			function sendMessage( form ) {
				if ( state.sending || ! state.activeConversation ) {
					return;
				}

				const textarea = form.querySelector( 'textarea[name="message"]' );
				if ( ! textarea ) {
					return;
				}

				const message = textarea.value.trim();
				if ( ! message ) {
					return;
				}

				state.sending = true;
				state.error = '';
				state.draft = message;
				state.shouldFocusInput = true;
				render();

				apiFetch( {
					path: `/wpch/v1/conversations/${ state.activeConversation.uuid }/messages`,
					method: 'POST',
					data: {
						sender: 'agent',
						message,
					},
				} )
					.then( () => {
						state.draft = '';
						fetchMessages( state.activeConversation.uuid );
					})
					.catch( ( error ) => {
						state.draft = message;
						handleError( error );
					} )
					.finally( () => {
						state.sending = false;
						render();
					} );
			}

		function handleError( error ) {
			let message = '';
			if ( error && error.message ) {
				message = error.message;
			} else if ( error && error.code ) {
				message = error.code;
			} else {
				message = 'Something went wrong.';
			}

			state.error = message;
			render();
		}

		function startPolling() {
			stopPolling();
			pollHandle = window.setInterval( () => {
				if ( state.activeConversation ) {
					fetchMessages( state.activeConversation.uuid );
				}
			}, pollInterval );

			conversationHandle = window.setInterval( fetchConversations, Math.max( pollInterval, 10000 ) );
		}

		function stopPolling() {
			if ( pollHandle ) {
				window.clearInterval( pollHandle );
			}

			if ( conversationHandle ) {
				window.clearInterval( conversationHandle );
			}
		}

		function escapeHtml( value ) {
			const div = document.createElement( 'div' );
			div.textContent = value || '';
			return div.innerHTML;
		}

		function escHtml__( text ) {
			return escapeHtml( text );
		}

		function formatDate( dateString ) {
			if ( ! dateString ) {
				return '';
			}
			try {
				const date = new Date( dateString.replace( ' ', 'T' ) );
				return date.toLocaleString();
			} catch ( e ) {
				return dateString;
			}
		}

		function labelForSender( sender ) {
			const botLabel = ( window.WPCHAdmin && window.WPCHAdmin.botLabel ) || 'AI Assistant';

			switch ( sender ) {
				case 'agent':
				case 'admin':
				case 'human':
					return 'Agent';
				case 'assistant':
					return botLabel;
				case 'system':
					return 'System';
				default:
					return 'Visitor';
			}
		}

		window.addEventListener( 'beforeunload', stopPolling );

		fetchConversations();
		startPolling();
		setTimeout( render, 0 );
	}
} )( window.wp || {} );
