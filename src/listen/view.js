/**
 * Front-end behavior: Listen button → site REST route → custom audio player.
 *
 * The <audio> element is the engine but stays hidden; controls are our own
 * buttons with icons applied as CSS background images (theme-overridable).
 * Progress and errors are announced through a role="status" live region.
 */

import { __ } from '@wordpress/i18n';

const SPEEDS = [ 1, 1.25, 1.5, 2 ];
const SKIP_SECONDS = 15;

const formatRate = ( rate ) => `${ rate.toFixed( rate === 1.25 ? 2 : 1 ) }x`;

const formatTime = ( seconds ) => {
	const whole = Math.floor( Number.isFinite( seconds ) ? seconds : 0 );
	const min = String( Math.floor( whole / 60 ) ).padStart( 2, '0' );
	const sec = String( whole % 60 ).padStart( 2, '0' );
	return `${ min }:${ sec }`;
};

function buildPlayer( url ) {
	const player = document.createElement( 'div' );
	player.className = 'puhuri-player';

	const labels = {
		seek: __( 'Seek', 'circleone-puhuri' ),
		play: __( 'Play', 'circleone-puhuri' ),
		pause: __( 'Pause', 'circleone-puhuri' ),
		back: __( 'Skip back 15 seconds', 'circleone-puhuri' ),
		forward: __( 'Skip forward 15 seconds', 'circleone-puhuri' ),
		speed: __( 'Playback speed', 'circleone-puhuri' ),
		mute: __( 'Mute', 'circleone-puhuri' ),
		unmute: __( 'Unmute', 'circleone-puhuri' ),
	};

	// Static markup only: translated labels are attached below with
	// setAttribute so a translation can never break out of an attribute.
	player.innerHTML = `
		<input type="range" class="puhuri-player__seek" min="0" max="100" step="any" value="0" disabled>
		<div class="puhuri-player__controls">
			<button type="button" class="puhuri-player__button puhuri-player__button--circled" data-action="toggle">
				<span class="puhuri-icon puhuri-icon--play" aria-hidden="true"></span>
			</button>
			<button type="button" class="puhuri-player__button" data-action="back" disabled>
				<span class="puhuri-icon puhuri-icon--rotate-ccw" aria-hidden="true"></span>
				<span class="puhuri-player__skip-num" aria-hidden="true">15</span>
			</button>
			<button type="button" class="puhuri-player__button" data-action="forward" disabled>
				<span class="puhuri-icon puhuri-icon--rotate-cw" aria-hidden="true"></span>
				<span class="puhuri-player__skip-num" aria-hidden="true">15</span>
			</button>
			<button type="button" class="puhuri-player__button puhuri-player__speed" data-action="speed">1.0x</button>
			<button type="button" class="puhuri-player__button" data-action="mute">
				<span class="puhuri-icon puhuri-icon--volume-2" aria-hidden="true"></span>
			</button>
			<span class="puhuri-player__time">00:00 / 00:00</span>
		</div>
	`;

	const initialLabels = {
		'.puhuri-player__seek': labels.seek,
		'[data-action="toggle"]': labels.play,
		'[data-action="back"]': labels.back,
		'[data-action="forward"]': labels.forward,
		'[data-action="speed"]': labels.speed,
		'[data-action="mute"]': labels.mute,
	};
	for ( const [ selector, label ] of Object.entries( initialLabels ) ) {
		player.querySelector( selector ).setAttribute( 'aria-label', label );
	}

	const audio = document.createElement( 'audio' );
	audio.src = url;
	audio.preload = 'metadata';
	player.appendChild( audio );

	const seek = player.querySelector( '.puhuri-player__seek' );
	const toggle = player.querySelector( '[data-action="toggle"]' );
	const toggleIcon = toggle.querySelector( '.puhuri-icon' );
	const speedButton = player.querySelector( '[data-action="speed"]' );
	const muteButton = player.querySelector( '[data-action="mute"]' );
	const muteIcon = muteButton.querySelector( '.puhuri-icon' );
	const time = player.querySelector( '.puhuri-player__time' );

	const renderTime = () => {
		time.textContent = `${ formatTime(
			audio.currentTime
		) } / ${ formatTime( audio.duration ) }`;
		const max = Number( seek.max );
		const pct = max > 0 ? ( Number( seek.value ) / max ) * 100 : 0;
		seek.style.setProperty( '--puhuri-progress', `${ pct }%` );
	};

	// Streamed audio may report Infinity/NaN duration until enough is known:
	// keep the seek bar and skip buttons disabled until the duration is real.
	const skips = player.querySelectorAll(
		'[data-action="back"], [data-action="forward"]'
	);
	const syncDuration = () => {
		if ( Number.isFinite( audio.duration ) && audio.duration > 0 ) {
			seek.max = audio.duration;
			seek.disabled = false;
			skips.forEach( ( skip ) => ( skip.disabled = false ) );
		}
		renderTime();
	};
	audio.addEventListener( 'loadedmetadata', syncDuration );
	audio.addEventListener( 'durationchange', syncDuration );

	let seeking = false;
	seek.addEventListener( 'pointerdown', () => {
		seeking = true;
	} );
	seek.addEventListener( 'pointerup', () => {
		seeking = false;
	} );
	// timeupdate fires only ~4×/s which reads as a jumpy thumb: while playing,
	// follow the clock with requestAnimationFrame instead. The timeupdate
	// listener stays for updates while paused (seeking, skip buttons).
	const followPlayhead = () => {
		if ( ! seeking ) {
			seek.value = audio.currentTime;
		}
		renderTime();
	};
	let playheadFrame;
	const tick = () => {
		followPlayhead();
		playheadFrame = window.requestAnimationFrame( tick );
	};
	audio.addEventListener( 'play', () => {
		playheadFrame = window.requestAnimationFrame( tick );
	} );
	audio.addEventListener( 'pause', () =>
		window.cancelAnimationFrame( playheadFrame )
	);
	audio.addEventListener( 'timeupdate', followPlayhead );
	audio.addEventListener( 'play', () => {
		toggleIcon.className = 'puhuri-icon puhuri-icon--pause';
		toggle.setAttribute( 'aria-label', labels.pause );
	} );
	audio.addEventListener( 'pause', () => {
		toggleIcon.className = 'puhuri-icon puhuri-icon--play';
		toggle.setAttribute( 'aria-label', labels.play );
	} );

	seek.addEventListener( 'input', () => {
		audio.currentTime = Math.min( seekableEnd(), Number( seek.value ) );
	} );
	toggle.addEventListener( 'click', () => {
		if ( audio.paused ) {
			audio.play();
		} else {
			audio.pause();
		}
	} );
	// Seeking past the seekable range on a stream without Range support makes
	// the browser restart it from 0: clamp every skip to what is seekable.
	const seekableEnd = () =>
		audio.seekable.length
			? audio.seekable.end( audio.seekable.length - 1 )
			: audio.currentTime;
	player
		.querySelector( '[data-action="back"]' )
		.addEventListener( 'click', () => {
			audio.currentTime = Math.max( 0, audio.currentTime - SKIP_SECONDS );
		} );
	player
		.querySelector( '[data-action="forward"]' )
		.addEventListener( 'click', () => {
			audio.currentTime = Math.min(
				seekableEnd(),
				audio.currentTime + SKIP_SECONDS
			);
		} );
	speedButton.addEventListener( 'click', () => {
		audio.playbackRate =
			SPEEDS[
				( SPEEDS.indexOf( audio.playbackRate ) + 1 ) % SPEEDS.length
			] || 1;
	} );
	// Label follows the engine, not the click: browsers may clamp the rate.
	audio.addEventListener( 'ratechange', () => {
		speedButton.textContent = formatRate( audio.playbackRate );
	} );
	muteButton.addEventListener( 'click', () => {
		audio.muted = ! audio.muted;
		muteIcon.className = `puhuri-icon puhuri-icon--${
			audio.muted ? 'volume-x' : 'volume-2'
		}`;
		muteButton.setAttribute(
			'aria-label',
			audio.muted ? labels.unmute : labels.mute
		);
	} );

	// Autoplay may be rejected (expired gesture, low-power mode): the UI
	// starts in the paused state and the `play` event flips it when real.
	audio.play().catch( () => {} );
	return { player, toggle, audio };
}

document.querySelectorAll( '.wp-block-puhuri-listen' ).forEach( ( block ) => {
	const button = block.querySelector( '.puhuri-listen__button' );
	if ( ! button ) {
		return;
	}

	const status = document.createElement( 'p' );
	status.className = 'puhuri-listen__status';
	status.setAttribute( 'role', 'status' );
	status.setAttribute( 'aria-live', 'polite' );
	block.appendChild( status );

	const buttonIcon = button.querySelector( '.puhuri-listen__button-icon' );

	button.addEventListener( 'click', async () => {
		button.disabled = true;
		// The spinner in the play circle is the visible loading state; the
		// status text is still set (visually hidden) for screen readers.
		buttonIcon.classList.replace(
			'puhuri-icon--play',
			'puhuri-icon--loader'
		);
		status.classList.add( 'puhuri-listen__status--sr-only' );
		status.textContent = __( 'Preparing…', 'circleone-puhuri' );

		try {
			const response = await fetch( block.dataset.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( {
					post: Number( block.dataset.postId ),
				} ),
			} );
			if ( ! response.ok ) {
				throw new Error( `HTTP ${ response.status }` );
			}
			const { url } = await response.json();

			const { player, toggle, audio } = buildPlayer( url );
			// The audio can still fail to load after this point:
			// without this the visitor is left with a player that silently does nothing.
			audio.addEventListener( 'error', () => {
				status.textContent = __(
					'Audio could not be loaded.',
					'circleone-puhuri'
				);
			} );
			status.classList.remove( 'puhuri-listen__status--sr-only' );
			status.textContent = '';
			button.replaceWith( player );
			toggle.focus();
		} catch {
			// Announce the failure and let the visitor retry.
			status.classList.remove( 'puhuri-listen__status--sr-only' );
			status.textContent = __(
				'Audio could not be loaded.',
				'circleone-puhuri'
			);
			buttonIcon.classList.replace(
				'puhuri-icon--loader',
				'puhuri-icon--play'
			);
			button.disabled = false;
		}
	} );
} );
