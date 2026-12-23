/*
 * PlotWeaver voice orbs, the same as in the PlotWeaver app: each voice owns a colour source (an abstract colour
 * artwork) seen through a glass ball. A still orb is drawn once; while the voice speaks, the orb runs a small
 * fluid simulation that follows the loudness of the audio.
 *
 * The fluid solver follows WebGL-Fluid-Simulation by Pavel Dobryakov, MIT licence
 * (github.com/PavelDoGreat/WebGL-Fluid-Simulation).
 */
( function () {
	'use strict';

	var LOOK = "\nfloat oh(vec2 p){vec3 q=fract(vec3(p.xyx)*.1031);q+=dot(q,q.yzx+33.33);return fract((q.x+q.y)*q.z);}\nfloat on(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);return mix(mix(oh(i),oh(i+vec2(1,0)),f.x),mix(oh(i+vec2(0,1)),oh(i+vec2(1,1)),f.x),f.y);}\nfloat ofbm(vec2 p){float v=0.,a=.5;mat2 m=mat2(.88,.48,-.48,.88);for(int i=0;i<4;i++){v+=a*on(p);p=m*p*2.+vec2(100.);a*=.5;}return v;}\nfloat oh3(vec3 p){p=fract(p*.1031);p+=dot(p,p.zyx+31.32);return fract((p.x+p.y)*p.z);}\nfloat on3(vec3 p){vec3 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);\n float a=mix(mix(oh3(i),oh3(i+vec3(1,0,0)),f.x),mix(oh3(i+vec3(0,1,0)),oh3(i+vec3(1,1,0)),f.x),f.y);\n float b=mix(mix(oh3(i+vec3(0,0,1)),oh3(i+vec3(1,0,1)),f.x),mix(oh3(i+vec3(0,1,1)),oh3(i+vec3(1,1,1)),f.x),f.y);\n return mix(a,b,f.z)*2.-1.;}\nfloat orbShape(vec2 f,float c,out vec2 q){\n q=vec2(ofbm(f),ofbm(f+vec2(1.)));\n vec2 w=vec2(ofbm(f+q+vec2(91.3,.55)+.15*c),ofbm(f+q-vec2(45.3,1.2)+.126*c));\n float g=ofbm(f+w);\n float sh=mix(.8,.66,clamp(g*g*2.75,0.,1.));\n sh=mix(sh,0.,clamp(length(q),0.,1.));\n return mix(sh,1.,clamp(abs(w.x),0.,1.));}\nvec3 orbGrain(vec3 col,float t){\n // film grain, fine and even across the ball (felt more than seen); it holds still, like printed grain\n float gr=oh(gl_FragCoord.xy);\n return clamp(col+(gr-.5)*.085,0.,1.);}\nvec3 orbColour(sampler2D tex,vec2 p,float t,float c,float amp,float seed){\n float r=length(p);\n float z=pow(sqrt(max(0.,1.-r*r)),1.1);\n vec2 st=p/(z*.35+1.)*.97*.5+.5;\n vec2 f=st*2.3+seed*11.;\n vec2 q=vec2(ofbm(f),ofbm(f+vec2(1.)));\n vec2 w=vec2(ofbm(f+q+vec2(91.3,.55)+.15*c),ofbm(f+q-vec2(45.3,1.2)+.13*c));\n float g=ofbm(f+w);\n float sh=mix(.8,.66,clamp(g*g*2.7,0.,1.));\n sh=mix(sh,0.,clamp(length(q)*.9,0.,1.));\n sh=mix(sh,1.,clamp(abs(w.x)*.9,0.,1.));\n vec2 nd=vec2(on(p*.9+vec2(t*.11,seed*7.)),on(p*.9+vec2(54.,54.)-vec2(seed*5.,t*.09)))-.5;\n st+=p*(sh-.5)*.18+nd*.07*(1.+amp*.4);\n vec3 col=texture2D(tex,st).rgb*1.06;\n return orbGrain(col,t);}\nvec3 orbLive(sampler2D tex,vec2 p,vec2 fluid,float t,float c,float amp,float seed){\n float r=length(p);\n float z=pow(sqrt(max(0.,1.-r*r)),1.1);\n // the glass ball\n vec2 st=p*.9/(z+1.)*.5+.5;\n // the colour pushed in and out from the centre by the warped noise\n vec2 q; float sh=orbShape(st*3.25+seed*11.,c,q);\n // the slow drift of the whole picture\n vec2 s0=p*.5+.5+seed*7.;\n vec2 nd=vec2(on3(vec3(s0*.65,t*.125)),on3(vec3(s0*.65+54.,t*.25)))*(1.+amp*.25);\n st-=fluid*.0011;\n st+=p*(sh-.5)*.65+nd*.15;\n vec3 col=texture2D(tex,st,2.5).rgb;\n // a soft light turning round inside the ball while the voice is loud\n float ang=atan(p.y,p.x);\n float band=on3(vec3(p*1.3,t*.25))*.5+.5;\n float rr=mix(.81,.4,band);\n float lt=(cos(ang-t)*.5+.5)*smoothstep(1.,mix(.25,1.,band*.5),r)*pow(smoothstep(.25,rr,r),2.);\n col+=vec3(clamp(pow(lt*min(amp*4.,1.),3.),0.,1.))*.25;\n return orbGrain(col*1.06,t);}\n";
	var VS = "#version 300 es\nin vec2 p; out vec2 uv; out vec2 vL; out vec2 vR; out vec2 vT; out vec2 vB; uniform vec2 tx;\nvoid main(){ uv=p*.5+.5; vL=uv-vec2(tx.x,0.); vR=uv+vec2(tx.x,0.); vT=uv+vec2(0.,tx.y); vB=uv-vec2(0.,tx.y); gl_Position=vec4(p,0.,1.); }";
	var SH = {
		"SPLAT": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D vel; uniform float R; uniform float force; uniform float turn;\nvoid main(){ vec2 d=uv-.5; float r=length(d); vec2 n=r>1e-4?d/r:vec2(0.);\n float ph=mod(r*2.-R,1.);\n float ring=smoothstep(0.,.15,ph)-smoothstep(.15,.3,ph);\n vec2 push=(n+vec2(-n.y,n.x)*turn)*ring*force*clamp(r*2.,0.,1.);\n o=vec4(texture(vel,uv).xy+push,0.,1.); }",
		"ADVECT": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D vel; uniform sampler2D src; uniform vec2 tx; uniform float dt; uniform float keep;\nvoid main(){ vec2 c=uv-dt*texture(vel,uv).xy*tx; o=vec4(keep*texture(src,c).xy,0.,1.); }",
		"CURL": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D vel;\nvoid main(){ float L=texture(vel,vL).y,R=texture(vel,vR).y,T=texture(vel,vT).x,B=texture(vel,vB).x; o=vec4(.5*(R-L-T+B),0.,0.,1.); }",
		"VORT": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D vel; uniform sampler2D crl; uniform float k; uniform float dt;\nvoid main(){ float L=texture(crl,vL).x,R=texture(crl,vR).x,T=texture(crl,vT).x,B=texture(crl,vB).x,C=texture(crl,uv).x;\n vec2 f=.5*vec2(abs(T)-abs(B),abs(R)-abs(L)); f/=length(f)+1e-4; f*=k*C; f.y*=-1.;\n o=vec4(texture(vel,uv).xy+f*dt,0.,1.); }",
		"DIV": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D vel;\nvoid main(){ vec2 C=texture(vel,uv).xy; float L=texture(vel,vL).x,R=texture(vel,vR).x,T=texture(vel,vT).y,B=texture(vel,vB).y;\n if(vL.x<0.)L=-C.x; if(vR.x>1.)R=-C.x; if(vT.y>1.)T=-C.y; if(vB.y<0.)B=-C.y; o=vec4(.5*(R-L+T-B),0.,0.,1.); }",
		"PRES": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D prs; uniform sampler2D dv;\nvoid main(){ float L=texture(prs,vL).x,R=texture(prs,vR).x,T=texture(prs,vT).x,B=texture(prs,vB).x; o=vec4((L+R+B+T-texture(dv,uv).x)*.25,0.,0.,1.); }",
		"BLUR": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D src; uniform vec2 tx; uniform vec2 dir;\nvoid main(){ vec2 a=dir*tx*1.3846, b=dir*tx*3.2308;\n o=vec4(texture(src,uv).xy*.227+(texture(src,uv+a).xy+texture(src,uv-a).xy)*.3162+(texture(src,uv+b).xy+texture(src,uv-b).xy)*.0703,0.,1.); }",
		"GRAD": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D prs; uniform sampler2D vel;\nvoid main(){ float L=texture(prs,vL).x,R=texture(prs,vR).x,T=texture(prs,vT).x,B=texture(prs,vB).x; o=vec4(texture(vel,uv).xy-vec2(R-L,T-B),0.,1.); }",
		"SHOW": "#version 300 es\nprecision highp float; precision highp sampler2D;\nin vec2 uv; in vec2 vL; in vec2 vR; in vec2 vT; in vec2 vB; out vec4 o; uniform sampler2D tex; uniform sampler2D vel; uniform float t; uniform float clock; uniform float amp; uniform float seed;\n#define texture2D texture\n\nfloat oh(vec2 p){vec3 q=fract(vec3(p.xyx)*.1031);q+=dot(q,q.yzx+33.33);return fract((q.x+q.y)*q.z);}\nfloat on(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);return mix(mix(oh(i),oh(i+vec2(1,0)),f.x),mix(oh(i+vec2(0,1)),oh(i+vec2(1,1)),f.x),f.y);}\nfloat ofbm(vec2 p){float v=0.,a=.5;mat2 m=mat2(.88,.48,-.48,.88);for(int i=0;i<4;i++){v+=a*on(p);p=m*p*2.+vec2(100.);a*=.5;}return v;}\nfloat oh3(vec3 p){p=fract(p*.1031);p+=dot(p,p.zyx+31.32);return fract((p.x+p.y)*p.z);}\nfloat on3(vec3 p){vec3 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);\n float a=mix(mix(oh3(i),oh3(i+vec3(1,0,0)),f.x),mix(oh3(i+vec3(0,1,0)),oh3(i+vec3(1,1,0)),f.x),f.y);\n float b=mix(mix(oh3(i+vec3(0,0,1)),oh3(i+vec3(1,0,1)),f.x),mix(oh3(i+vec3(0,1,1)),oh3(i+vec3(1,1,1)),f.x),f.y);\n return mix(a,b,f.z)*2.-1.;}\nfloat orbShape(vec2 f,float c,out vec2 q){\n q=vec2(ofbm(f),ofbm(f+vec2(1.)));\n vec2 w=vec2(ofbm(f+q+vec2(91.3,.55)+.15*c),ofbm(f+q-vec2(45.3,1.2)+.126*c));\n float g=ofbm(f+w);\n float sh=mix(.8,.66,clamp(g*g*2.75,0.,1.));\n sh=mix(sh,0.,clamp(length(q),0.,1.));\n return mix(sh,1.,clamp(abs(w.x),0.,1.));}\nvec3 orbGrain(vec3 col,float t){\n // film grain, fine and even across the ball (felt more than seen); it holds still, like printed grain\n float gr=oh(gl_FragCoord.xy);\n return clamp(col+(gr-.5)*.085,0.,1.);}\nvec3 orbColour(sampler2D tex,vec2 p,float t,float c,float amp,float seed){\n float r=length(p);\n float z=pow(sqrt(max(0.,1.-r*r)),1.1);\n vec2 st=p/(z*.35+1.)*.97*.5+.5;\n vec2 f=st*2.3+seed*11.;\n vec2 q=vec2(ofbm(f),ofbm(f+vec2(1.)));\n vec2 w=vec2(ofbm(f+q+vec2(91.3,.55)+.15*c),ofbm(f+q-vec2(45.3,1.2)+.13*c));\n float g=ofbm(f+w);\n float sh=mix(.8,.66,clamp(g*g*2.7,0.,1.));\n sh=mix(sh,0.,clamp(length(q)*.9,0.,1.));\n sh=mix(sh,1.,clamp(abs(w.x)*.9,0.,1.));\n vec2 nd=vec2(on(p*.9+vec2(t*.11,seed*7.)),on(p*.9+vec2(54.,54.)-vec2(seed*5.,t*.09)))-.5;\n st+=p*(sh-.5)*.18+nd*.07*(1.+amp*.4);\n vec3 col=texture2D(tex,st).rgb*1.06;\n return orbGrain(col,t);}\nvec3 orbLive(sampler2D tex,vec2 p,vec2 fluid,float t,float c,float amp,float seed){\n float r=length(p);\n float z=pow(sqrt(max(0.,1.-r*r)),1.1);\n // the glass ball\n vec2 st=p*.9/(z+1.)*.5+.5;\n // the colour pushed in and out from the centre by the warped noise\n vec2 q; float sh=orbShape(st*3.25+seed*11.,c,q);\n // the slow drift of the whole picture\n vec2 s0=p*.5+.5+seed*7.;\n vec2 nd=vec2(on3(vec3(s0*.65,t*.125)),on3(vec3(s0*.65+54.,t*.25)))*(1.+amp*.25);\n st-=fluid*.0011;\n st+=p*(sh-.5)*.65+nd*.15;\n vec3 col=texture2D(tex,st,2.5).rgb;\n // a soft light turning round inside the ball while the voice is loud\n float ang=atan(p.y,p.x);\n float band=on3(vec3(p*1.3,t*.25))*.5+.5;\n float rr=mix(.81,.4,band);\n float lt=(cos(ang-t)*.5+.5)*smoothstep(1.,mix(.25,1.,band*.5),r)*pow(smoothstep(.25,rr,r),2.);\n col+=vec3(clamp(pow(lt*min(amp*4.,1.),3.),0.,1.))*.25;\n return orbGrain(col*1.06,t);}\n\nvoid main(){ vec2 p=uv*2.-1.; float r=length(p); if(r>1.){o=vec4(0.);return;}\n // vel here is the fluid after a wide soft blur, so it only ever bends the colour in smooth, broad waves\n vec2 v=texture(vel,uv).xy; if(!(abs(v.x)<1e4&&abs(v.y)<1e4)) v=vec2(0.);\n vec3 col=orbLive(tex,p,clamp(v,-600.,600.),t,clock,amp,seed);\n o=vec4(col,1.-smoothstep(.994,1.,r)); }"
	};
	var RES = 256;
	var SIM = 96;
	var STILL_FRAG = 'precision highp float;varying vec2 uv;uniform float t,amp,seed;uniform sampler2D tex;' + LOOK +
		'void main(){float r=length(uv);if(r>1.)discard;vec3 col=orbColour(tex,uv,t,t*2.25,amp,seed);gl_FragColor=vec4(col,1.-smoothstep(.994,1.,r));}';
	var STILL_VERT = 'attribute vec2 p;varying vec2 uv;void main(){uv=p;gl_Position=vec4(p,0,1);}';

	/* Hand-picked colours for the voices on PlotWeaver's own pages; every other voice gets one from its id. */
	var ORB_FOR_VOICE = { joseph: 0, aderonke: 1, maryam: 2, chinwe: 12, aliyu: 13, olusegun: 8, ovie: 10, zawadi: 4, tesfaye: 6, agyeman: 3, storm: 0 };

	function hash( text ) {
		var h = 2166136261;
		for ( var i = 0; i < text.length; i++ ) {
			h ^= text.charCodeAt( i );
			h = Math.imul( h, 16777619 );
		}
		return ( h >>> 0 ) / 4294967295;
	}

	function look( id ) {
		var pal = Object.prototype.hasOwnProperty.call( ORB_FOR_VOICE, id ) ? ORB_FOR_VOICE[ id ] : Math.floor( hash( id + ':palette' ) * 16 ) % 16;
		return { seed: hash( id ), palette: pal };
	}

	function source( base, pal ) {
		return base + 'orbs/s' + ( pal < 10 ? '0' : '' ) + pal + '.webp';
	}

	/* The still orb: one shared WebGL context draws it once and hands back a picture. */
	var still = null;
	function stillRenderer() {
		if ( still !== null ) {
			return still;
		}
		still = false;
		try {
			var canvas = document.createElement( 'canvas' );
			canvas.width = canvas.height = RES;
			var gl = canvas.getContext( 'webgl', { premultipliedAlpha: false, preserveDrawingBuffer: true, antialias: true } );
			if ( ! gl ) {
				return still;
			}
			var sh = function ( type, src ) {
				var s = gl.createShader( type );
				gl.shaderSource( s, src );
				gl.compileShader( s );
				return s;
			};
			var prog = gl.createProgram();
			gl.attachShader( prog, sh( gl.VERTEX_SHADER, STILL_VERT ) );
			gl.attachShader( prog, sh( gl.FRAGMENT_SHADER, STILL_FRAG ) );
			gl.linkProgram( prog );
			if ( ! gl.getProgramParameter( prog, gl.LINK_STATUS ) ) {
				return still;
			}
			gl.useProgram( prog );
			gl.bindBuffer( gl.ARRAY_BUFFER, gl.createBuffer() );
			gl.bufferData( gl.ARRAY_BUFFER, new Float32Array( [ -1, -1, 1, -1, -1, 1, 1, 1 ] ), gl.STATIC_DRAW );
			var loc = gl.getAttribLocation( prog, 'p' );
			gl.enableVertexAttribArray( loc );
			gl.vertexAttribPointer( loc, 2, gl.FLOAT, false, 0, 0 );
			gl.enable( gl.BLEND );
			gl.blendFunc( gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA );
			still = { gl: gl, canvas: canvas, prog: prog };
		} catch ( e ) {
			still = false;
		}
		return still;
	}

	function drawStill( img, id, base, done ) {
		var r = stillRenderer();
		var lk = look( id );
		if ( ! r ) {
			done( null, lk );
			return;
		}
		var pic = new Image();
		pic.onload = function () {
			var gl = r.gl;
			var tx = gl.createTexture();
			gl.bindTexture( gl.TEXTURE_2D, tx );
			gl.texImage2D( gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, pic );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.MIRRORED_REPEAT );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.MIRRORED_REPEAT );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR );
			gl.viewport( 0, 0, RES, RES );
			gl.clearColor( 0, 0, 0, 0 );
			gl.clear( gl.COLOR_BUFFER_BIT );
			gl.uniform1i( gl.getUniformLocation( r.prog, 'tex' ), 0 );
			gl.uniform1f( gl.getUniformLocation( r.prog, 't' ), lk.seed * 40 );
			gl.uniform1f( gl.getUniformLocation( r.prog, 'amp' ), 0 );
			gl.uniform1f( gl.getUniformLocation( r.prog, 'seed' ), lk.seed );
			gl.drawArrays( gl.TRIANGLE_STRIP, 0, 4 );
			img.src = r.canvas.toDataURL( 'image/png' );
			gl.deleteTexture( tx );
			done( pic, lk );
		};
		pic.onerror = function () {
			done( null, lk );
		};
		pic.src = source( base, lk.palette );
	}

	/* The speaking orb: the same look, moved by a fluid simulation that follows the voice. */
	function fluid( canvas ) {
		var gl = canvas.getContext( 'webgl2', { premultipliedAlpha: false, alpha: true, antialias: false } );
		if ( ! gl || ! gl.getExtension( 'EXT_color_buffer_float' ) ) {
			return null;
		}
		var sh = function ( type, src ) {
			var s = gl.createShader( type );
			gl.shaderSource( s, src );
			gl.compileShader( s );
			return s;
		};
		var vs = sh( gl.VERTEX_SHADER, VS );
		var prog = function ( fs ) {
			var p = gl.createProgram();
			gl.attachShader( p, vs );
			gl.attachShader( p, sh( gl.FRAGMENT_SHADER, fs ) );
			gl.bindAttribLocation( p, 0, 'p' );
			gl.linkProgram( p );
			if ( ! gl.getProgramParameter( p, gl.LINK_STATUS ) ) {
				throw new Error( 'link' );
			}
			var cache = {};
			return { p: p, u: function ( k ) {
				if ( ! ( k in cache ) ) {
					cache[ k ] = gl.getUniformLocation( p, k );
				}
				return cache[ k ];
			} };
		};
		var P = {};
		try {
			Object.keys( SH ).forEach( function ( k ) {
				P[ k ] = prog( SH[ k ] );
			} );
		} catch ( e ) {
			return null;
		}
		gl.bindBuffer( gl.ARRAY_BUFFER, gl.createBuffer() );
		gl.bufferData( gl.ARRAY_BUFFER, new Float32Array( [ -1, -1, 1, -1, -1, 1, 1, 1 ] ), gl.STATIC_DRAW );
		gl.enableVertexAttribArray( 0 );
		gl.vertexAttribPointer( 0, 2, gl.FLOAT, false, 0, 0 );
		var fbo = function () {
			var tex = gl.createTexture();
			gl.bindTexture( gl.TEXTURE_2D, tex );
			gl.texImage2D( gl.TEXTURE_2D, 0, gl.RG16F, SIM, SIM, 0, gl.RG, gl.HALF_FLOAT, null );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE );
			gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE );
			var fb = gl.createFramebuffer();
			gl.bindFramebuffer( gl.FRAMEBUFFER, fb );
			gl.framebufferTexture2D( gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, tex, 0 );
			gl.clearColor( 0, 0, 0, 1 );
			gl.clear( gl.COLOR_BUFFER_BIT );
			return { tex: tex, fb: fb };
		};
		var pair = function () {
			var p = { read: fbo(), write: fbo() };
			p.swap = function () {
				var t = p.read;
				p.read = p.write;
				p.write = t;
			};
			return p;
		};
		return { gl: gl, P: P, vel: pair(), prs: pair(), crl: fbo(), dv: fbo(), soft: pair(), pic: gl.createTexture() };
	}

	/**
	 * Start the speaking orb on a canvas. level() returns the loudness now, 0 to 1.
	 * Returns { stop } or null when the browser cannot draw it.
	 */
	function speak( canvas, pic, lk, level ) {
		var ctx = fluid( canvas );
		if ( ! ctx ) {
			return null;
		}
		var gl = ctx.gl, P = ctx.P, vel = ctx.vel, prs = ctx.prs, crl = ctx.crl, dv = ctx.dv, soft = ctx.soft;
		gl.bindTexture( gl.TEXTURE_2D, ctx.pic );
		gl.texImage2D( gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, pic );
		gl.generateMipmap( gl.TEXTURE_2D );
		gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR );
		gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR );
		gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.MIRRORED_REPEAT );
		gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.MIRRORED_REPEAT );
		var seed = lk.seed;
		var bind = function ( unit, tex ) {
			gl.activeTexture( gl.TEXTURE0 + unit );
			gl.bindTexture( gl.TEXTURE_2D, tex );
			return unit;
		};
		var pass = function ( prog, target, set ) {
			gl.useProgram( prog.p );
			gl.uniform2f( prog.u( 'tx' ), 1 / SIM, 1 / SIM );
			set( prog.u );
			if ( target ) {
				gl.viewport( 0, 0, SIM, SIM );
				gl.bindFramebuffer( gl.FRAMEBUFFER, target.fb );
			} else {
				gl.viewport( 0, 0, canvas.width, canvas.height );
				gl.bindFramebuffer( gl.FRAMEBUFFER, null );
			}
			gl.drawArrays( gl.TRIANGLE_STRIP, 0, 4 );
		};
		var raf = 0, last = performance.now(), smooth = 0, clock = seed * 40, drift = seed * 40, ringR = 0;
		var loop = function ( now ) {
			var dt = Math.min( 0.033, ( now - last ) / 1000 );
			last = now;
			var target = Math.max( 0, Math.min( 1, level() ) );
			smooth += ( target - smooth ) * ( target > smooth ? 0.55 : 0.22 );
			clock += dt * ( 0.03 + smooth * 3.6 );
			drift += dt * ( 0.01 + smooth * 1.5 );
			ringR = ( ringR + dt * ( 0.25 + smooth * 0.6 ) ) % 1;
			if ( smooth > 0.02 ) {
				pass( P.SPLAT, vel.write, function ( u ) {
					gl.uniform1i( u( 'vel' ), bind( 0, vel.read.tex ) );
					gl.uniform1f( u( 'R' ), ringR );
					gl.uniform1f( u( 'force' ), smooth * 140 );
					gl.uniform1f( u( 'turn' ), Math.sin( clock * 0.7 + seed * 6 ) * 0.6 );
				} );
				vel.swap();
			}
			pass( P.CURL, crl, function ( u ) {
				gl.uniform1i( u( 'vel' ), bind( 0, vel.read.tex ) );
			} );
			pass( P.VORT, vel.write, function ( u ) {
				gl.uniform1i( u( 'vel' ), bind( 0, vel.read.tex ) );
				gl.uniform1i( u( 'crl' ), bind( 1, crl.tex ) );
				gl.uniform1f( u( 'k' ), 4 );
				gl.uniform1f( u( 'dt' ), dt );
			} );
			vel.swap();
			pass( P.DIV, dv, function ( u ) {
				gl.uniform1i( u( 'vel' ), bind( 0, vel.read.tex ) );
			} );
			for ( var i = 0; i < 16; i++ ) {
				pass( P.PRES, prs.write, function ( u ) {
					gl.uniform1i( u( 'prs' ), bind( 0, prs.read.tex ) );
					gl.uniform1i( u( 'dv' ), bind( 1, dv.tex ) );
				} );
				prs.swap();
			}
			pass( P.GRAD, vel.write, function ( u ) {
				gl.uniform1i( u( 'prs' ), bind( 0, prs.read.tex ) );
				gl.uniform1i( u( 'vel' ), bind( 1, vel.read.tex ) );
			} );
			vel.swap();
			pass( P.ADVECT, vel.write, function ( u ) {
				gl.uniform1i( u( 'vel' ), bind( 0, vel.read.tex ) );
				gl.uniform1i( u( 'src' ), bind( 0, vel.read.tex ) );
				gl.uniform1f( u( 'dt' ), dt );
				gl.uniform1f( u( 'keep' ), 0.94 );
			} );
			vel.swap();
			var srcTex = vel.read.tex;
			[ 0, 1 ].forEach( function () {
				[ [ 1, 0 ], [ 0, 1 ] ].forEach( function ( d ) {
					var from = srcTex;
					pass( P.BLUR, soft.write, function ( u ) {
						gl.uniform1i( u( 'src' ), bind( 0, from ) );
						gl.uniform2f( u( 'dir' ), d[ 0 ], d[ 1 ] );
					} );
					soft.swap();
					srcTex = soft.read.tex;
				} );
			} );
			gl.clearColor( 0, 0, 0, 0 );
			gl.bindFramebuffer( gl.FRAMEBUFFER, null );
			gl.clear( gl.COLOR_BUFFER_BIT );
			pass( P.SHOW, null, function ( u ) {
				gl.uniform1i( u( 'tex' ), bind( 0, ctx.pic ) );
				gl.uniform1f( u( 't' ), drift );
				gl.uniform1i( u( 'vel' ), bind( 1, srcTex ) );
				gl.uniform1f( u( 'clock' ), clock );
				gl.uniform1f( u( 'amp' ), smooth );
				gl.uniform1f( u( 'seed' ), seed );
			} );
			raf = requestAnimationFrame( loop );
		};
		raf = requestAnimationFrame( loop );
		return { stop: function () {
			cancelAnimationFrame( raf );
		} };
	}

	/* How loud a stretch of audio is, 0 to 1 (the app's loudness scale: -42 dB silence, -9 dB full). */
	function loudness( buf ) {
		var sum = 0, peak = 0;
		for ( var i = 0; i < buf.length; i++ ) {
			var x = buf[ i ];
			sum += x * x;
			var a = x < 0 ? -x : x;
			if ( a > peak ) {
				peak = a;
			}
		}
		var rms = Math.sqrt( sum / buf.length );
		if ( rms < 1e-5 ) {
			return 0;
		}
		var db = 20 * Math.log10( rms * 0.8 + peak * 0.2 );
		return Math.max( 0, Math.min( 1, ( db + 42 ) / 33 ) );
	}

	window.PlotWeaverOrb = { look: look, drawStill: drawStill, speak: speak, loudness: loudness, source: source };
} )();
