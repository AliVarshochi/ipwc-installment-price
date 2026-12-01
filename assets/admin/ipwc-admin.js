/**
 * IPWC — اسکریپت پنل مدیریت (نسخهٔ ۲)
 * بدون وابستگی به کتابخانه‌ی خارجی؛ فقط wp.media برای انتخاب لوگو.
 * © Ali Varshochi
 */
( function () {
	'use strict';

	var cfg = window.IPWC_ADMIN || { i18n: {} };
	var t = cfg.i18n || {};

	/* ---------------------------------------------------------------
	   ابزارها
	---------------------------------------------------------------- */
	function qs( sel, ctx ) { return ( ctx || document ).querySelector( sel ); }
	function qsa( sel, ctx ) { return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) ); }
	function on( root, type, sel, fn ) {
		root.addEventListener( type, function ( e ) {
			var el = e.target.closest ? e.target.closest( sel ) : null;
			if ( el && root.contains( el ) ) { fn.call( el, e, el ); }
		} );
	}

	/** تبدیل ارقام فارسی/عربی و جداکننده‌ها به عدد */
	function toNum( v ) {
		v = String( v == null ? '' : v );
		var fa = '۰۱۲۳۴۵۶۷۸۹', ar = '٠١٢٣٤٥٦٧٨٩', out = '', i, c, a, b;
		for ( i = 0; i < v.length; i++ ) {
			c = v.charAt( i ); a = fa.indexOf( c ); b = ar.indexOf( c );
			out += a > -1 ? a : ( b > -1 ? b : ( c === '٫' ? '.' : c ) );
		}
		out = out.replace( /[^0-9.]/g, '' );
		return parseFloat( out ) || 0;
	}

	var nf = null;
	function fmt( n ) {
		if ( ! nf ) {
			try { nf = new Intl.NumberFormat( 'fa-IR', { maximumFractionDigits: cfg.decimals || 0 } ); }
			catch ( e ) { nf = { format: function ( x ) { return String( x ); } }; }
		}
		return nf.format( n );
	}
	function money( n ) { return fmt( n ) + ' ' + ( cfg.currency || '' ); }

	function roundDec( v, d ) { var p = Math.pow( 10, d || 0 ); return Math.round( v * p ) / p; }
	function roundPrice( v ) {
		var m = cfg.roundMode, s = parseFloat( cfg.roundTo ) || 0;
		if ( m === 'none' || s <= 0 ) { return roundDec( v, cfg.decimals ); }
		if ( m === 'up' ) { v = Math.ceil( v / s ) * s; }
		else if ( m === 'down' ) { v = Math.floor( v / s ) * s; }
		else { v = Math.round( v / s ) * s; }
		return roundDec( v, cfg.decimals );
	}

	/* ---------------------------------------------------------------
	   پیام موفقیت/خطا: پارامتر را از نشانی برمی‌داریم تا با رفرش تکرار نشود
	---------------------------------------------------------------- */
	( function () {
		try {
			var u = new URL( window.location.href );
			if ( u.searchParams.has( 'ipwc_gp_msg' ) && window.history.replaceState ) {
				u.searchParams.delete( 'ipwc_gp_msg' );
				window.history.replaceState( null, '', u.toString() );
			}
		} catch ( e ) { /* مرورگر قدیمی */ }
	}() );

	/* ---------------------------------------------------------------
	   فیلترهای فهرست: با تغییر، خودکار اعمال شوند
	---------------------------------------------------------------- */
	on( document, 'change', '[data-autosubmit] select', function ( e, el ) { el.form.submit(); } );

	/* ---------------------------------------------------------------
	   گفت‌وگوی تأیید حذف
	---------------------------------------------------------------- */
	var dlg = qs( '#ipa-dialog' );
	on( document, 'click', '.ipa-confirm', function ( e, a ) {
		e.preventDefault();
		var text = a.getAttribute( 'data-text' ) || t.confirmText || '';
		if ( ! dlg || typeof dlg.showModal !== 'function' ) {
			if ( window.confirm( text ) ) { window.location.href = a.href; }
			return;
		}
		qs( '#ipa-dlg-title', dlg ).textContent = a.getAttribute( 'data-title' ) || t.confirmTitle || '';
		qs( '#ipa-dlg-text', dlg ).textContent = text;
		qs( '#ipa-dlg-ok', dlg ).setAttribute( 'href', a.href );
		dlg.showModal();
	} );
	if ( dlg ) {
		dlg.addEventListener( 'click', function ( e ) { if ( e.target === dlg ) { dlg.close(); } } );
	}

	/* ---------------------------------------------------------------
	   لوگوی درگاه
	---------------------------------------------------------------- */
	function logoParts( el ) {
		var head = el.closest( '.ipa-gwc-h' );
		return { head: head, box: qs( '.ipa-logo', head ) };
	}
	on( document, 'click', '.ipa-logo-btn, .ipa-logo-pick', function ( e, btn ) {
		e.preventDefault();
		if ( ! window.wp || ! wp.media ) { return; }
		var parts = logoParts( btn ), box = parts.box, tile = qs( '.ipa-logo-btn', box );
		var frame = wp.media( { title: t.logoTitle, button: { text: t.logoBtn }, multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first().toJSON();
			var url = ( a.sizes && a.sizes.thumbnail ) ? a.sizes.thumbnail.url : a.url;
			qs( '.ipa-logo-id', box ).value = a.id;
			var img = qs( 'img', box );
			if ( ! img ) { img = document.createElement( 'img' ); img.alt = ''; tile.textContent = ''; tile.appendChild( img ); }
			img.src = url;
			parts.head.classList.add( 'has-img' );
			markDirty( box.closest( 'form' ) );
		} );
		frame.open();
	} );
	on( document, 'click', '.ipa-logo-x', function ( e, x ) {
		e.preventDefault();
		var parts = logoParts( x ), box = parts.box;
		qs( '.ipa-logo-id', box ).value = 0;
		var img = qs( 'img', box );
		if ( img ) { img.parentNode.removeChild( img ); }
		var ph = qs( '.ipa-logo-btn', box );
		ph.innerHTML = ph.getAttribute( 'data-empty' ) || '';
		parts.head.classList.remove( 'has-img' );
		markDirty( box.closest( 'form' ) );
	} );

	/* ---------------------------------------------------------------
	   ردیابی تغییرات ذخیره‌نشده
	---------------------------------------------------------------- */
	var dirty = false, submitting = false;
	function markDirty( form ) {
		if ( ! form ) { return; }
		dirty = true;
		var msg = qs( '.ipa-bar-msg', form );
		if ( msg ) { msg.textContent = t.dirty; msg.classList.add( 'is-dirty' ); }
	}
	qsa( 'form[data-watch]' ).forEach( function ( form ) {
		form.addEventListener( 'input', function () { markDirty( form ); } );
		form.addEventListener( 'change', function () { markDirty( form ); } );
		form.addEventListener( 'submit', function () { submitting = true; } );
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty && ! submitting ) { e.preventDefault(); e.returnValue = ''; }
	} );

	/* ---------------------------------------------------------------
	   فرم قانون
	---------------------------------------------------------------- */
	var form = qs( '#ipa-rule-form' );
	if ( form ) { initRuleForm( form ); }

	function initRuleForm( f ) {
		var gw = qs( '#ipa-gw', f ), pval = qs( '#ipa-pval', f ), dval = qs( '#ipa-dval', f ), sample = qs( '#ipa-sample', f );

		function target() { var c = qs( 'input[name="rule[target]"]:checked', f ); return c ? c.value : 'all'; }
		function mode() { var c = qs( 'input[name="rule[price_mode]"]:checked', f ); return c ? c.value : 'none'; }
		function punit() { var c = qs( 'input[name="rule[price_unit]"]:checked', f ); return c ? c.value : 'percent'; }
		function dunit() { var c = qs( 'input[name="rule[discount_unit]"]:checked', f ); return c ? c.value : 'percent'; }

		function syncTarget() {
			qs( '#ipa-sec-product', f ).classList.toggle( 'ipa-hidden', target() !== 'product' );
			qs( '#ipa-sec-cats', f ).classList.toggle( 'ipa-hidden', target() !== 'category' );
		}
		function syncPrice() {
			var m = mode(), exact = m === 'exact';
			qs( '#ipa-pval-wrap', f ).classList.toggle( 'ipa-hidden', m === 'none' );
			qs( '#ipa-punit', f ).classList.toggle( 'ipa-hidden', exact );
			qs( '#ipa-psuffix', f ).classList.toggle( 'ipa-hidden', ! exact );
			qs( '#ipa-pval-label', f ).textContent = exact ? t.priceExact : ( m === 'decrease' ? t.priceDown : t.priceUp );
		}

		/* ----- رسید محاسبه‌ی زنده ----- */
		function calc() {
			var base = toNum( sample.value ), m = mode(), pu = punit(), pv = toNum( pval.value );
			var dv = toNum( dval.value ), du = dunit();
			var op = m === 'decrease' ? -1 : 1, g = base;
			if ( m === 'exact' ) { g = Math.max( 0, pv ); }
			else if ( m === 'increase' || m === 'decrease' ) { g = pu === 'percent' ? base + base * pv / 100 * op : base + pv * op; }
			g = roundPrice( Math.max( 0, g ) );
			var d = du === 'percent' ? g * dv / 100 : dv;
			d = Math.min( Math.max( 0, d ), g );
			var fin = roundPrice( g - d );
			d = g - fin;
			var adj = g - base;

			qs( '#rc-base' ).textContent = money( base );

			var adjRow = qs( '#rc-adj-row' ), adjEl = qs( '#rc-adj' );
			adjRow.classList.toggle( 'is-none', m === 'none' );
			if ( m === 'none' ) {
				qs( '#rc-adj-t' ).textContent = t.rcNoChange;
				adjEl.textContent = '—'; adjEl.className = '';
			} else {
				qs( '#rc-adj-t' ).textContent = m === 'exact' ? t.rcExact : ( adj < 0 ? t.rcDown : t.rcUp );
				adjEl.textContent = m === 'exact' ? money( g ) : ( adj === 0 ? '—' : ( adj > 0 ? '+ ' : '− ' ) + money( Math.abs( adj ) ) );
				adjEl.className = adj > 0 ? 'ipa-rc-up' : ( adj < 0 ? 'ipa-rc-down' : '' );
			}
			qs( '#rc-gw' ).textContent = money( g );

			var dRow = qs( '#rc-disc-row' ), dEl = qs( '#rc-disc' );
			dRow.classList.toggle( 'is-none', d <= 0 );
			dEl.textContent = d > 0 ? '− ' + money( d ) : '—';
			dEl.className = d > 0 ? 'ipa-rc-down' : '';

			qs( '#rc-final' ).textContent = money( fin );

			var opt = gw && gw.options[ gw.selectedIndex ];
			var n = opt ? parseInt( opt.getAttribute( 'data-inst' ), 10 ) || 0 : 0;
			var box = qs( '#rc-inst' );
			box.hidden = n < 2;
			if ( n >= 2 ) {
				qs( '#rc-inst-n' ).textContent = fmt( n ) + ' ' + t.installment;
				qs( '#rc-inst-v' ).textContent = t.each + ' ' + money( roundDec( fin / n, cfg.decimals ) );
			}
		}

		syncTarget(); syncPrice(); calc();
		f.addEventListener( 'change', function ( e ) {
			var n = e.target.name || e.target.id;
			if ( n === 'rule[target]' ) { syncTarget(); }
			if ( n === 'rule[price_mode]' ) { syncPrice(); }
			calc();
		} );
		f.addEventListener( 'input', function ( e ) {
			if ( e.target === pval || e.target === dval || e.target === sample ) { calc(); }
		} );
		sample.addEventListener( 'blur', function () { var v = toNum( sample.value ); sample.value = v > 0 ? fmt( v ) : ''; calc(); } );

		/* ----- اعتبارسنجی درجا ----- */
		function clearErrors() {
			qsa( '.ipa-err', f ).forEach( function ( n ) { n.parentNode.removeChild( n ); } );
			qsa( '.has-err', f ).forEach( function ( n ) { n.classList.remove( 'has-err' ); } );
			var box = qs( '#ipa-errsum' ); box.hidden = true; box.innerHTML = '';
			qsa( '[aria-invalid]', f ).forEach( function ( n ) { n.removeAttribute( 'aria-invalid' ); } );
		}
		function addError( list, fieldWrap, focusEl, msg ) {
			var p = document.createElement( 'p' );
			p.className = 'ipa-err'; p.textContent = msg; p.id = 'ipa-err-' + list.length;
			fieldWrap.classList.add( 'has-err' );
			fieldWrap.appendChild( p );
			if ( focusEl ) { focusEl.setAttribute( 'aria-invalid', 'true' ); focusEl.setAttribute( 'aria-describedby', p.id ); }
			list.push( { msg: msg, el: focusEl } );
		}
		f.addEventListener( 'submit', function ( e ) {
			clearErrors();
			var errs = [], tg = target();
			if ( ! gw.value ) { addError( errs, gw.closest( '.ipa-field' ), gw, t.errGateway ); }
			if ( tg === 'product' && ! qs( '#ipa-chips .ipa-chip' ) ) { addError( errs, qs( '#ipa-sec-product' ), qs( '#ipa-psearch' ), t.errProducts ); }
			if ( tg === 'category' && ! qs( '.ipa-cats input:checked' ) ) { addError( errs, qs( '#ipa-sec-cats' ), qs( '#ipa-cat-filter' ), t.errCats ); }
			if ( mode() === 'none' && toNum( dval.value ) <= 0 ) { addError( errs, qs( '#ipa-dval' ).closest( '.ipa-field' ), dval, t.errEmpty ); }
			else if ( mode() !== 'none' && toNum( pval.value ) <= 0 ) { addError( errs, qs( '#ipa-pval-wrap' ), pval, t.errPrice ); }
			if ( ! errs.length ) { return; }
			e.preventDefault();
			submitting = false;
			var box = qs( '#ipa-errsum' );
			var ul = errs.map( function ( x, i ) { return '<li><a href="#" data-i="' + i + '"></a></li>'; } ).join( '' );
			box.innerHTML = '<div>' + ( cfg.alertIcon || '' ) + '<span>' + t.errTitle + '</span></div><ul>' + ul + '</ul>';
			qsa( 'a', box ).forEach( function ( a, i ) {
				a.textContent = errs[ i ].msg;
				a.addEventListener( 'click', function ( ev ) { ev.preventDefault(); if ( errs[ i ].el ) { errs[ i ].el.focus(); } } );
			} );
			box.hidden = false; box.focus();
		} );

		/* ----- انتخاب چند محصول ----- */
		var chips = qs( '#ipa-chips', f ), empty = qs( '#ipa-chips-empty', f ), res = qs( '#ipa-psearch-res', f ), inp = qs( '#ipa-psearch', f );
		var timer = null, ctrl = null;
		function chipsEmpty() { empty.classList.toggle( 'ipa-hidden', !! qs( '.ipa-chip', chips ) ); }
		function addChip( id, text ) {
			if ( ! id || qs( '.ipa-chip[data-id="' + id + '"]', chips ) ) { return; }
			var c = document.createElement( 'span' ); c.className = 'ipa-chip'; c.setAttribute( 'data-id', id );
			var s = document.createElement( 'span' ); s.textContent = text;
			var sm = document.createElement( 'small' ); sm.textContent = '#' + id;
			var b = document.createElement( 'button' ); b.type = 'button'; b.setAttribute( 'aria-label', t.remove + ' ' + text ); b.innerHTML = cfg.xIcon || '×';
			var h = document.createElement( 'input' ); h.type = 'hidden'; h.name = 'rule[product_ids][]'; h.value = id;
			c.appendChild( s ); c.appendChild( sm ); c.appendChild( b ); c.appendChild( h );
			chips.appendChild( c ); chipsEmpty();
		}
		function closeRes() { res.classList.remove( 'is-open' ); res.innerHTML = ''; }
		inp.addEventListener( 'input', function () {
			var q = inp.value.trim();
			clearTimeout( timer );
			if ( q.length < 2 ) { closeRes(); return; }
			timer = setTimeout( function () {
				if ( ctrl && ctrl.abort ) { ctrl.abort(); }
				ctrl = window.AbortController ? new AbortController() : null;
				var body = new URLSearchParams( { action: 'ipwc_gp_admin_search_products', nonce: cfg.nonce, q: q } );
				fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( r ) {
						res.innerHTML = '';
						var items = ( r && r.success && r.data && r.data.items ) ? r.data.items : [];
						items.forEach( function ( it ) {
							var b = document.createElement( 'button' ); b.type = 'button';
							b.setAttribute( 'data-id', it.id ); b.setAttribute( 'data-text', it.text );
							var s = document.createElement( 'span' ); s.textContent = ( qs( '.ipa-chip[data-id="' + it.id + '"]', chips ) ? '✓ ' : '' ) + it.text;
							var sm = document.createElement( 'small' ); sm.textContent = '#' + it.id;
							b.appendChild( s ); b.appendChild( sm ); res.appendChild( b );
						} );
						if ( ! items.length ) { var n = document.createElement( 'div' ); n.className = 'ipa-nores'; n.textContent = t.noResult; res.appendChild( n ); }
						res.classList.add( 'is-open' );
					} )
					.catch( function ( err ) { if ( err && err.name === 'AbortError' ) { return; } closeRes(); } );
			}, 300 );
		} );
		inp.addEventListener( 'keydown', function ( e ) {
			var first = qs( 'button', res );
			if ( e.key === 'Enter' ) { e.preventDefault(); if ( first ) { first.click(); } }
			else if ( e.key === 'ArrowDown' && first ) { e.preventDefault(); first.focus(); }
			else if ( e.key === 'Escape' ) { closeRes(); }
		} );
		res.addEventListener( 'keydown', function ( e ) {
			var cur = document.activeElement, nx;
			if ( e.key === 'ArrowDown' ) { nx = cur.nextElementSibling; }
			else if ( e.key === 'ArrowUp' ) { nx = cur.previousElementSibling || inp; }
			else if ( e.key === 'Escape' ) { closeRes(); inp.focus(); return; }
			else { return; }
			e.preventDefault(); if ( nx ) { nx.focus(); }
		} );
		on( res, 'click', 'button', function ( e, b ) {
			addChip( parseInt( b.getAttribute( 'data-id' ), 10 ), b.getAttribute( 'data-text' ) );
			inp.value = ''; closeRes(); inp.focus(); markDirty( f );
		} );
		on( chips, 'click', '.ipa-chip button', function ( e, b ) { b.closest( '.ipa-chip' ).remove(); chipsEmpty(); markDirty( f ); inp.focus(); } );
		document.addEventListener( 'click', function ( e ) { if ( ! e.target.closest( '.ipa-search' ) ) { closeRes(); } } );

		/* ----- دسته‌بندی‌ها ----- */
		var cf = qs( '#ipa-cat-filter', f );
		if ( cf ) {
			cf.addEventListener( 'input', function () {
				var q = cf.value.trim().toLowerCase();
				qsa( '.ipa-cats label', f ).forEach( function ( l ) { l.style.display = ( ! q || l.textContent.toLowerCase().indexOf( q ) !== -1 ) ? '' : 'none'; } );
			} );
		}
	}

	/* ---------------------------------------------------------------
	   صفحه‌ی درگاه‌ها
	---------------------------------------------------------------- */
	function syncBadge( card ) {
		var n = parseInt( qs( '.ipa-inst', card ).value, 10 ) || 0;
		var b = qs( '[data-badge]', card );
		if ( ! b ) { return; }
		if ( n >= 2 ) { b.textContent = t.instBadge.replace( '%s', fmt( Math.min( 120, n ) ) ); b.className = 'ipa-pill ipa-pill--brand'; }
		else { b.textContent = t.cashBadge; b.className = 'ipa-pill'; }
		b.setAttribute( 'data-badge', '' );
	}
	on( document, 'click', '.ipa-stp', function ( e, btn ) {
		var inp = qs( '.ipa-inst', btn.closest( '.ipa-gwcard' ) ), v = parseInt( toNum( inp.value ), 10 ) || 0;
		if ( btn.getAttribute( 'data-d' ) === '1' ) { v = v < 2 ? 2 : Math.min( 120, v + 1 ); }
		else { v = v <= 2 ? 0 : v - 1; }
		inp.value = v >= 2 ? v : '';
		inp.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	on( document, 'input', '.ipa-inst', function ( e, el ) { syncBadge( el.closest( '.ipa-gwcard' ) ); } );
	on( document, 'click', '.ipa-tok', function ( e, btn ) {
		var inp = document.getElementById( btn.getAttribute( 'data-for' ) ), tok = btn.getAttribute( 'data-token' );
		if ( ! inp ) { return; }
		var s = inp.selectionStart == null ? inp.value.length : inp.selectionStart, en = inp.selectionEnd == null ? s : inp.selectionEnd;
		inp.value = inp.value.slice( 0, s ) + tok + inp.value.slice( en );
		inp.focus(); inp.setSelectionRange( s + tok.length, s + tok.length );
		inp.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );

	/* ---------------------------------------------------------------
	   صفحه‌ی تنظیمات
	---------------------------------------------------------------- */
	var sform = qs( '#ipa-settings' );
	if ( sform ) {
		var fieldVal = function ( name ) {
			var el = qs( '[name="set[' + name + ']"]', sform );
			if ( ! el ) { return ''; }
			return el.type === 'checkbox' ? ( el.checked ? 'on' : 'off' ) : el.value;
		};
		var deps = function () {
			qsa( '[data-dep]', sform ).forEach( function ( row ) {
				var p = row.getAttribute( 'data-dep' ).split( '=' );
				row.classList.toggle( 'is-inactive', fieldVal( p[ 0 ] ) !== p[ 1 ] );
			} );
		};
		deps();
		sform.addEventListener( 'change', deps );

		var look = qs( '#ipa-look' );
		var colors = function () {
			[ [ 'primary_color', '--ipa-p' ], [ 'discount_color', '--ipa-d' ] ].forEach( function ( x ) {
				var el = qs( '[name="set[' + x[ 0 ] + ']"]', sform );
				if ( ! el ) { return; }
				if ( look ) { look.style.setProperty( x[ 1 ], el.value ); }
				var code = qs( '[data-hex="' + x[ 0 ] + '"]', sform );
				if ( code ) { code.textContent = el.value; }
			} );
		};
		colors();
		sform.addEventListener( 'input', function ( e ) { if ( e.target.type === 'color' ) { colors(); } } );

		// راهنمای بخش جاری در فهرست کناری
		var links = qsa( '.ipa-toc a' );
		if ( 'IntersectionObserver' in window && links.length ) {
			var io = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( en ) {
					if ( en.isIntersecting ) {
						links.forEach( function ( l ) { l.classList.toggle( 'is-cur', l.getAttribute( 'href' ) === '#' + en.target.id ); } );
					}
				} );
			}, { rootMargin: '-20% 0px -70% 0px' } );
			qsa( '.ipa-sec' ).forEach( function ( s ) { io.observe( s ); } );
		}
	}
}() );
