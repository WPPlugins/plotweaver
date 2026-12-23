/*
 * PlotWeaver "Listen to this article" player: the PlotWeaver app's audio player (orb, name, flag, wave, seek bar,
 * time), playing a post's audio parts one after another as one recording.
 */
( function () {
	'use strict';

	function clock( s ) {
		s = Number.isFinite( s ) ? Math.max( 0, Math.floor( s ) ) : 0;
		return Math.floor( s / 60 ) + ':' + String( s % 60 ).padStart( 2, '0' );
	}

	/* Dark when the theme's background is dark, whatever the device setting. */
	function isDark( el ) {
		var node = el.parentElement;
		while ( node ) {
			var bg = getComputedStyle( node ).backgroundColor;
			var m = bg && bg.match( /rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/ );
			if ( m && ( m[ 4 ] === undefined || parseFloat( m[ 4 ] ) > 0.5 ) ) {
				return 0.2126 * m[ 1 ] + 0.7152 * m[ 2 ] + 0.0722 * m[ 3 ] < 110;
			}
			node = node.parentElement;
		}
		return false;
	}

	function setup( root ) {
		var data;
		try {
			data = JSON.parse( root.getAttribute( 'data-plotweaver' ) );
		} catch ( e ) {
			return;
		}
		if ( ! data || ! data.parts || ! data.parts.length ) {
			return;
		}
		var Orb = window.PlotWeaverOrb;
		var base = root.getAttribute( 'data-assets' );
		var parts = data.parts;
		var total = data.seconds;
		var starts = [];
		var acc = 0;
		parts.forEach( function ( p ) {
			starts.push( acc );
			acc += p.seconds;
		} );

		if ( isDark( root ) ) {
			root.classList.add( 'is-dark' );
		}
		var toggle = root.querySelector( '.plotweaver-toggle' );
		var orbBox = root.querySelector( '.plotweaver-orb' );
		var img = orbBox.querySelector( 'img' );
		var canvas = orbBox.querySelector( 'canvas' );
		var seek = root.querySelector( '.plotweaver-seek' );
		var fill = root.querySelector( '.plotweaver-fill' );
		var knob = root.querySelector( '.plotweaver-knob' );
		var time = root.querySelector( '.plotweaver-time' );
		var noise = root.querySelector( '.plotweaver-orb-noise' );
		if ( noise ) {
			noise.style.backgroundImage = 'url(' + base + 'orb-noise.png)';
		}

		var voice = root.getAttribute( 'data-voice' ) || 'storm';
		var colour = null;
		var lk = Orb ? Orb.look( voice ) : null;
		if ( Orb ) {
			orbBox.style.backgroundImage = 'url(' + Orb.source( base, lk.palette ) + ')';
			Orb.drawStill( img, voice, base, function ( pic ) {
				colour = pic;
				if ( img.src ) {
					orbBox.style.backgroundImage = 'none';
				}
			} );
		}
		var px = Math.round( toggle.offsetWidth * Math.min( 2, window.devicePixelRatio || 1 ) ) || 112;
		canvas.width = canvas.height = px;

		var audio = new Audio();
		audio.preload = 'none';
		var index = -1;
		var started = false;
		var orbRun = null;

		/* The loudness of what is playing, for the orb. Only same-site audio can be measured. */
		var analyser = null;
		var buf = null;
		function level() {
			if ( audio.paused ) {
				return 0;
			}
			if ( analyser ) {
				analyser.an.getFloatTimeDomainData( buf );
				if ( analyser.ctx.state === 'suspended' ) {
					analyser.ctx.resume();
				}
				return Orb.loudness( buf );
			}
			return 0.35;
		}
		function listen() {
			if ( analyser || ! window.AudioContext ) {
				return;
			}
			try {
				if ( new URL( parts[ 0 ].src, location.href ).origin !== location.origin ) {
					return;
				}
				var ctx = new AudioContext();
				var an = ctx.createAnalyser();
				an.fftSize = 1024;
				ctx.createMediaElementSource( audio ).connect( an );
				an.connect( ctx.destination );
				analyser = { ctx: ctx, an: an };
				buf = new Float32Array( an.fftSize );
			} catch ( e ) {
				analyser = null;
			}
		}

		function speaking( on ) {
			if ( on && ! orbRun && Orb && colour ) {
				orbRun = Orb.speak( canvas, colour, lk, level );
			}
			if ( ! on && orbRun ) {
				orbRun.stop();
				orbRun = null;
			}
			root.classList.toggle( 'is-speaking', !! ( on && orbRun ) );
		}

		function load( i, at, andPlay ) {
			index = i;
			audio.src = parts[ i ].src;
			var go = function () {
				audio.removeEventListener( 'loadedmetadata', go );
				if ( at ) {
					audio.currentTime = at;
				}
				if ( andPlay ) {
					audio.play();
				}
			};
			audio.addEventListener( 'loadedmetadata', go );
			audio.load();
		}

		function now() {
			return index < 0 ? 0 : starts[ index ] + ( audio.currentTime || 0 );
		}

		function show( t ) {
			var pct = total ? Math.min( 100, ( t / total ) * 100 ) : 0;
			fill.style.width = pct + '%';
			knob.style.left = pct + '%';
			time.textContent = clock( t ) + ' / ' + clock( total );
			seek.setAttribute( 'aria-valuenow', String( Math.round( t ) ) );
		}

		function jump( t ) {
			t = Math.max( 0, Math.min( total, t ) );
			var i = parts.length - 1;
			while ( i > 0 && starts[ i ] > t ) {
				i--;
			}
			var at = Math.max( 0, t - starts[ i ] );
			if ( ! started ) {
				started = true;
				listen();
				load( i, at, false );
			} else if ( i === index ) {
				audio.currentTime = at;
			} else {
				load( i, at, ! audio.paused );
			}
			show( t );
		}

		toggle.addEventListener( 'click', function () {
			if ( ! started ) {
				started = true;
				listen();
				load( 0, 0, true );
				return;
			}
			if ( audio.paused ) {
				audio.play();
			} else {
				audio.pause();
			}
		} );

		audio.addEventListener( 'playing', function () {
			root.classList.add( 'is-playing' );
			toggle.setAttribute( 'aria-label', toggle.getAttribute( 'data-pause' ) );
			speaking( true );
		} );
		audio.addEventListener( 'pause', function () {
			if ( audio.ended && index < parts.length - 1 ) {
				return;
			}
			root.classList.remove( 'is-playing' );
			toggle.setAttribute( 'aria-label', toggle.getAttribute( 'data-play' ) );
			speaking( false );
		} );
		audio.addEventListener( 'timeupdate', function () {
			show( now() );
		} );
		audio.addEventListener( 'ended', function () {
			if ( index < parts.length - 1 ) {
				load( index + 1, 0, true );
				return;
			}
			root.classList.remove( 'is-playing' );
			toggle.setAttribute( 'aria-label', toggle.getAttribute( 'data-play' ) );
			speaking( false );
			started = false;
			index = -1;
			show( 0 );
		} );

		seek.addEventListener( 'pointerdown', function ( e ) {
			var r = seek.getBoundingClientRect();
			jump( Math.max( 0, Math.min( 1, ( e.clientX - r.left ) / r.width ) ) * total );
		} );
		seek.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'ArrowRight' ) {
				jump( now() + 5 );
				e.preventDefault();
			}
			if ( e.key === 'ArrowLeft' ) {
				jump( now() - 5 );
				e.preventDefault();
			}
		} );
		show( 0 );
	}

	function start() {
		var players = document.querySelectorAll( '.plotweaver-player[data-plotweaver]' );
		for ( var i = 0; i < players.length; i++ ) {
			setup( players[ i ] );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
