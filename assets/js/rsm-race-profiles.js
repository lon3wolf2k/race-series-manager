/**
 * Race profiles widget: tapping a race morphs the elevation profile into
 * that race's profile and shows its labels, start/finish and details.
 */
( function () {
    'use strict';

    var DURATION = 700;

    function parseYs( el, fallbackLength ) {
        var raw = el.getAttribute( 'data-ys' ) || '';
        var ys = raw ? raw.split( ',' ).map( Number ) : [];
        if ( ! ys.length ) {
            ys = [];
            for ( var i = 0; i < ( fallbackLength || 2 ); i++ ) {
                ys.push( 100 );
            }
        }
        return ys;
    }

    function linePath( ys ) {
        var n = ys.length;
        var d = '';
        for ( var i = 0; i < n; i++ ) {
            var x = n > 1 ? ( 1000 * i ) / ( n - 1 ) : 0;
            d += ( i ? 'L' : 'M' ) + x.toFixed( 1 ) + ',' + ys[ i ].toFixed( 2 );
        }
        return d;
    }

    function areaPath( ys ) {
        return linePath( ys ) + 'L1000,100L0,100Z';
    }

    function ease( t ) {
        return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
    }

    function init( root ) {
        var area = root.querySelector( '.rsm-rp__area' );
        var line = root.querySelector( '.rsm-rp__line' );
        var buttons = root.querySelectorAll( '.rsm-rp__race, .rsm-rp-card' );
        var panels = root.querySelectorAll( '.rsm-rp__labels, .rsm-rp__ends, .rsm-rp__info' );
        var labelSets = root.querySelectorAll( '.rsm-rp__labels' );
        var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
        var samples = 2;
        var data = [];
        var current = 0;
        var frame = null;

        Array.prototype.forEach.call( labelSets, function ( el ) {
            var ys = parseYs( el );
            samples = Math.max( samples, ys.length );
        } );
        Array.prototype.forEach.call( labelSets, function ( el ) {
            data[ Number( el.getAttribute( 'data-race-index' ) ) ] = parseYs( el, samples );
            if ( el.classList.contains( 'is-active' ) ) {
                current = Number( el.getAttribute( 'data-race-index' ) );
            }
        } );

        var shown = data[ current ].slice();

        function draw( ys ) {
            area.setAttribute( 'd', areaPath( ys ) );
            line.setAttribute( 'd', linePath( ys ) );
        }

        function select( index ) {
            if ( index === current || ! data[ index ] ) {
                return;
            }
            current = index;

            Array.prototype.forEach.call( buttons, function ( b ) {
                var on = Number( b.getAttribute( 'data-race-index' ) ) === index;
                b.classList.toggle( 'is-active', on );
                b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
                if ( b.classList.contains( 'rsm-rp-card' ) && b.parentNode ) {
                    b.parentNode.classList.toggle( 'is-active', on );
                }
            } );

            Array.prototype.forEach.call( panels, function ( p ) {
                var on = Number( p.getAttribute( 'data-race-index' ) ) === index;
                p.hidden = ! on;
                p.classList.remove( 'is-entering' );
                p.classList.toggle( 'is-active', on );
                if ( on && ! reduce ) {
                    // Restart the entry animation.
                    void p.offsetWidth;
                    p.classList.add( 'is-entering' );
                }
            } );

            var from = shown.slice();
            var to = data[ index ];
            if ( frame ) {
                window.cancelAnimationFrame( frame );
            }
            if ( reduce ) {
                shown = to.slice();
                draw( shown );
                return;
            }
            var start = null;
            function step( ts ) {
                if ( null === start ) {
                    start = ts;
                }
                var t = Math.min( 1, ( ts - start ) / DURATION );
                var k = ease( t );
                for ( var i = 0; i < to.length; i++ ) {
                    var a = undefined !== from[ i ] ? from[ i ] : 100;
                    shown[ i ] = a + ( to[ i ] - a ) * k;
                }
                draw( shown );
                frame = t < 1 ? window.requestAnimationFrame( step ) : null;
            }
            frame = window.requestAnimationFrame( step );
        }

        Array.prototype.forEach.call( buttons, function ( b ) {
            b.addEventListener( 'click', function () {
                select( Number( b.getAttribute( 'data-race-index' ) ) );

                // Cards below the profile: bring the profile back into view
                // when it has scrolled off the top of the screen.
                if ( b.classList.contains( 'rsm-rp-card' ) ) {
                    var chart = root.querySelector( '.rsm-rp__chart' );
                    if ( chart && chart.getBoundingClientRect().top < 0 && chart.scrollIntoView ) {
                        chart.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'start' } );
                    }
                }
            } );
        } );

        draw( shown );
        root.classList.add( 'is-ready' );
    }

    function boot() {
        var roots = document.querySelectorAll( '[data-rsm-race-profiles]' );
        Array.prototype.forEach.call( roots, function ( root ) {
            if ( ! root.classList.contains( 'is-ready' ) ) {
                init( root );
            }
        } );
    }

    if ( 'loading' === document.readyState ) {
        document.addEventListener( 'DOMContentLoaded', boot );
    } else {
        boot();
    }
}() );
