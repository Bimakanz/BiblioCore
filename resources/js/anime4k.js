/**
 * Lightweight real-time WebGL 1.0 Anime4K + FidelityFX CAS upscaler.
 *
 * Designed for both mobile and laptop GPUs:
 * - Lazy-loaded only when the user enables Anime4K (0 KB on initial page load).
 * - Source-resolution ping-pong passes (Anime4K DarkenLines + ThinLines) run at
 *   native video resolution so 3x3 sampling aligns with original 480p/720p ink lines
 *   while keeping mobile GPU fill-rate minimal.
 * - Final display pass applies sharp resampling + FidelityFX Contrast-Adaptive
 *   Sharpening (CAS) with local min/max anti-ringing clamp (zero halos).
 * - Driven by requestVideoFrameCallback (~24fps for anime, 0% GPU when paused/hidden).
 * - Automatic CORS-taint fallback and frame-time watchdog to prevent stutter.
 */

const VERT_SRC = `
attribute vec2 a_pos;
varying vec2 v_uv;
void main() {
    v_uv = a_pos * 0.5 + 0.5;
    gl_Position = vec4(a_pos, 0.0, 1.0);
}
`;

// Pass 1 (source resolution): Anime4K DarkenLines + Bloc97 ThinLines directional push
const FRAG_THIN_DARKEN = `
#ifdef GL_FRAGMENT_PRECISION_HIGH
precision highp float;
#else
precision mediump float;
#endif

uniform sampler2D u_tex;
uniform vec2 u_texel;
uniform float u_darken;
uniform float u_thin;
varying vec2 v_uv;

float luma(vec3 c) {
    return dot(c, vec3(0.299, 0.587, 0.114));
}

void main() {
    vec2 dx = vec2(u_texel.x, 0.0);
    vec2 dy = vec2(0.0, u_texel.y);

    vec3 tl = texture2D(u_tex, v_uv - dx + dy).rgb;
    vec3 tc = texture2D(u_tex, v_uv + dy).rgb;
    vec3 tr = texture2D(u_tex, v_uv + dx + dy).rgb;
    vec3 ml = texture2D(u_tex, v_uv - dx).rgb;
    vec3 mc = texture2D(u_tex, v_uv).rgb;
    vec3 mr = texture2D(u_tex, v_uv + dx).rgb;
    vec3 bl = texture2D(u_tex, v_uv - dx - dy).rgb;
    vec3 bc = texture2D(u_tex, v_uv - dy).rgb;
    vec3 br = texture2D(u_tex, v_uv + dx - dy).rgb;

    float ltl = luma(tl);
    float ltc = luma(tc);
    float ltr = luma(tr);
    float lml = luma(ml);
    float lmc = luma(mc);
    float lmr = luma(mr);
    float lbl = luma(bl);
    float lbc = luma(bc);
    float lbr = luma(br);

    // 1. Anime4K ThinLines: push blurry dark-line fringe toward the brighter neighbor
    //    when opposite neighbors bracket a dark stroke.
    vec3 pushed = mc;
    float maxL = lmc;
    vec3 bestLight = mc;

    // Horizontal bracket (left vs right)
    float minH = min(lml, lmr);
    float maxH = max(lml, lmr);
    if (minH < lmc && maxH > maxL) {
        maxL = maxH;
        bestLight = (lml > lmr) ? ml : mr;
    }

    // Vertical bracket (top vs bottom)
    float minV = min(ltc, lbc);
    float maxV = max(ltc, lbc);
    if (minV < lmc && maxV > maxL) {
        maxL = maxV;
        bestLight = (ltc > lbc) ? tc : bc;
    }

    // Diagonal 1 (tl vs br)
    float minD1 = min(ltl, lbr);
    float maxD1 = max(ltl, lbr);
    if (minD1 < lmc && maxD1 > maxL) {
        maxL = maxD1;
        bestLight = (ltl > lbr) ? tl : br;
    }

    // Diagonal 2 (tr vs bl)
    float minD2 = min(ltr, lbl);
    float maxD2 = max(ltr, lbl);
    if (minD2 < lmc && maxD2 > maxL) {
        maxL = maxD2;
        bestLight = (ltr > lbl) ? tr : bl;
    }

    float edgeDiff = clamp((maxL - lmc) * 2.2, 0.0, 1.0);
    pushed = mix(mc, bestLight, u_thin * edgeDiff);

    // 2. Anime4K DarkenLines: selectively reinforce faded dark ink outlines
    //    without darkening bright backgrounds or skin tones.
    float avg8 = (ltl + ltc + ltr + lml + lmr + lbl + lbc + lbr) * 0.125;
    float valley = max(0.0, avg8 - luma(pushed));
    float darkMask = smoothstep(0.015, 0.14, valley);
    float darkFactor = clamp(valley * u_darken * darkMask, 0.0, 0.24);
    vec3 outRgb = pushed * (1.0 - darkFactor);

    gl_FragColor = vec4(clamp(outRgb, 0.0, 1.0), 1.0);
}
`;

// Final pass (display resolution): Sharp resampling + FidelityFX CAS + Anti-ringing clamp
const FRAG_UPSCALE_CAS = `
#ifdef GL_FRAGMENT_PRECISION_HIGH
precision highp float;
#else
precision mediump float;
#endif

uniform sampler2D u_tex;
uniform vec2 u_srcSize;
uniform vec2 u_texel;
uniform float u_sharp;
uniform float u_vibrance;
varying vec2 v_uv;

void main() {
    // Sub-pixel bicubic-like sharpening offset so upscaled anime edges stay crisp
    vec2 p = v_uv * u_srcSize;
    vec2 f = fract(p - 0.5);
    vec2 smoothF = f * f * (3.0 - 2.0 * f);
    vec2 sharpUv = (floor(p - 0.5) + 0.5 + mix(f, smoothF, 0.55)) * u_texel;

    vec3 c  = texture2D(u_tex, sharpUv).rgb;
    vec3 n  = texture2D(u_tex, sharpUv + vec2(0.0,  u_texel.y)).rgb;
    vec3 s  = texture2D(u_tex, sharpUv + vec2(0.0, -u_texel.y)).rgb;
    vec3 e  = texture2D(u_tex, sharpUv + vec2( u_texel.x, 0.0)).rgb;
    vec3 w  = texture2D(u_tex, sharpUv + vec2(-u_texel.x, 0.0)).rgb;

    vec3 nw = texture2D(u_tex, sharpUv + vec2(-u_texel.x,  u_texel.y)).rgb;
    vec3 ne = texture2D(u_tex, sharpUv + vec2( u_texel.x,  u_texel.y)).rgb;
    vec3 sw = texture2D(u_tex, sharpUv + vec2(-u_texel.x, -u_texel.y)).rgb;
    vec3 se = texture2D(u_tex, sharpUv + vec2( u_texel.x, -u_texel.y)).rgb;

    // Soft local min/max bounds (3x3 cross + full 3x3 average) for anti-ringing
    vec3 mn5 = min(c, min(min(n, s), min(e, w)));
    vec3 mx5 = max(c, max(max(n, s), max(e, w)));
    vec3 mn9 = min(mn5, min(min(nw, ne), min(sw, se)));
    vec3 mx9 = max(mx5, max(max(nw, ne), max(sw, se)));
    vec3 mn = (mn5 + mn9) * 0.5;
    vec3 mx = (mx5 + mx9) * 0.5;

    // AMD FidelityFX CAS adaptive sharpening weight (auto-attenuates high-contrast edges)
    vec3 rcpM = 1.0 / max(mx, vec3(0.001));
    vec3 amp = sqrt(clamp(min(mn, 1.0 - mx) * rcpM, 0.0, 1.0));
    vec3 wt = amp * (-u_sharp);

    vec3 outRgb = (c + (n + s + e + w) * wt) / (1.0 + 4.0 * wt);
    outRgb = clamp(outRgb, mn9, mx9);

    // Subtle natural vibrance (lifts muted midtones without clipping highlights)
    if (u_vibrance > 0.001) {
        float l = dot(outRgb, vec3(0.299, 0.587, 0.114));
        float sat = max(outRgb.r, max(outRgb.g, outRgb.b)) - min(outRgb.r, min(outRgb.g, outRgb.b));
        float boost = 1.0 + u_vibrance * (1.0 - sat);
        outRgb = clamp(mix(vec3(l), outRgb, boost), 0.0, 1.0);
    }

    gl_FragColor = vec4(outRgb, 1.0);
}
`;

// Single-pass mobile shader (mediump): zero FBO ping-pong, 5-tap cross CAS + gentle ink darken
const FRAG_MOBILE_CAS = `
precision mediump float;

uniform sampler2D u_tex;
uniform vec2 u_texel;
uniform float u_darken;
uniform float u_sharp;
uniform float u_vibrance;
varying vec2 v_uv;

float luma(vec3 c) {
    return dot(c, vec3(0.299, 0.587, 0.114));
}

void main() {
    vec3 c = texture2D(u_tex, v_uv).rgb;
    vec3 n = texture2D(u_tex, v_uv + vec2(0.0,  u_texel.y)).rgb;
    vec3 s = texture2D(u_tex, v_uv + vec2(0.0, -u_texel.y)).rgb;
    vec3 e = texture2D(u_tex, v_uv + vec2( u_texel.x, 0.0)).rgb;
    vec3 w = texture2D(u_tex, v_uv + vec2(-u_texel.x, 0.0)).rgb;

    vec3 mn = min(c, min(min(n, s), min(e, w)));
    vec3 mx = max(c, max(max(n, s), max(e, w)));

    vec3 rcpM = 1.0 / max(mx, vec3(0.002));
    vec3 amp = sqrt(clamp(min(mn, 1.0 - mx) * rcpM, 0.0, 1.0));
    vec3 wt = amp * (-u_sharp);

    vec3 outRgb = clamp((c + (n + s + e + w) * wt) / (1.0 + 4.0 * wt), mn, mx);

    // Subtle dark ink-line reinforcement
    float avg4 = (luma(n) + luma(s) + luma(e) + luma(w)) * 0.25;
    float valley = max(0.0, avg4 - luma(outRgb));
    float darkFactor = clamp(valley * u_darken * smoothstep(0.02, 0.14, valley), 0.0, 0.18);
    outRgb *= (1.0 - darkFactor);

    if (u_vibrance > 0.001) {
        float l = luma(outRgb);
        float sat = max(outRgb.r, max(outRgb.g, outRgb.b)) - min(outRgb.r, min(outRgb.g, outRgb.b));
        outRgb = clamp(mix(vec3(l), outRgb, 1.0 + u_vibrance * (1.0 - sat)), 0.0, 1.0);
    }

    gl_FragColor = vec4(outRgb, 1.0);
}
`;

export class Anime4KEngine {
    constructor(videoEl, canvasEl, options = {}) {
        this.video = videoEl;
        this.canvas = canvasEl;
        this.onFallback = typeof options.onFallback === 'function' ? options.onFallback : null;
        this.onActiveChange = typeof options.onActiveChange === 'function' ? options.onActiveChange : null;
        this.isMobile = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches)
            || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');

        this.gl = null;
        this.quadBuf = null;
        this.progThin = null;
        this.progCas = null;
        this.progMobileCas = null;
        this.srcTex = null;
        this.fboA = null;
        this.texA = null;
        this.fboB = null;
        this.texB = null;
        this.fboW = 0;
        this.fboH = 0;

        this.preset = 'fast';
        this.running = false;
        this.contextLost = false;
        this.corsBlocked = false;
        this.hasDrawn = false;

        this.vfcId = null;
        this.rafId = null;
        this.lastVideoTime = -1;

        // Real playback quality / GPU frame-rate watchdog state
        this.scaleFactor = 1.0;
        this.downgradedFromHq = false;
        this.watchdogStage = 0;
        this.windowStartTs = 0;
        this.windowFrames = 0;
        this.windowStartDropped = 0;

        this._boundContextLost = (e) => {
            e.preventDefault();
            this.contextLost = true;
            this.stop();
            if (this.onFallback) this.onFallback('webgl');
        };
        this._boundVisibility = () => {
            if (!this.running) return;
            if (document.hidden) {
                this._cancelLoop();
            } else {
                this._scheduleNext();
            }
        };
    }

    isActive() {
        return this.running && this.hasDrawn && !this.corsBlocked && !this.contextLost;
    }

    resetCorsState() {
        this.corsBlocked = false;
        this.hasDrawn = false;
        this.lastVideoTime = -1;
    }

    _initGl() {
        if (this.gl && !this.contextLost) return true;
        if (!this.canvas) return false;

        const attrs = {
            alpha: false,
            antialias: false,
            depth: false,
            stencil: false,
            preserveDrawingBuffer: false,
            powerPreference: this.isMobile ? 'default' : 'high-performance',
        };
        const gl = this.canvas.getContext('webgl', attrs) || this.canvas.getContext('experimental-webgl', attrs);
        if (!gl) return false;

        this.gl = gl;
        this.contextLost = false;
        this.canvas.removeEventListener('webglcontextlost', this._boundContextLost);
        this.canvas.addEventListener('webglcontextlost', this._boundContextLost, false);

        if (this.isMobile) {
            this.progMobileCas = this._createProgram(VERT_SRC, FRAG_MOBILE_CAS);
            if (!this.progMobileCas) {
                this.destroy();
                return false;
            }
        } else {
            this.progThin = this._createProgram(VERT_SRC, FRAG_THIN_DARKEN);
            this.progCas = this._createProgram(VERT_SRC, FRAG_UPSCALE_CAS);
            if (!this.progThin || !this.progCas) {
                this.destroy();
                return false;
            }
        }

        this.quadBuf = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, this.quadBuf);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([
            -1, -1, 1, -1, -1, 1,
            -1, 1, 1, -1, 1, 1,
        ]), gl.STATIC_DRAW);

        this.srcTex = this._createTexture();
        gl.disable(gl.DEPTH_TEST);
        gl.disable(gl.BLEND);
        return true;
    }

    _compileShader(type, source) {
        const gl = this.gl;
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
            if (window.console) console.warn('[Anime4K] shader compile error:', gl.getShaderInfoLog(shader));
            gl.deleteShader(shader);
            return null;
        }
        return shader;
    }

    _createProgram(vsSrc, fsSrc) {
        const gl = this.gl;
        const vs = this._compileShader(gl.VERTEX_SHADER, vsSrc);
        const fs = this._compileShader(gl.FRAGMENT_SHADER, fsSrc);
        if (!vs || !fs) {
            if (vs) gl.deleteShader(vs);
            if (fs) gl.deleteShader(fs);
            return null;
        }
        const prog = gl.createProgram();
        gl.attachShader(prog, vs);
        gl.attachShader(prog, fs);
        gl.linkProgram(prog);
        gl.deleteShader(vs);
        gl.deleteShader(fs);
        if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
            if (window.console) console.warn('[Anime4K] program link error:', gl.getProgramInfoLog(prog));
            gl.deleteProgram(prog);
            return null;
        }
        return {
            program: prog,
            a_pos: gl.getAttribLocation(prog, 'a_pos'),
            u_tex: gl.getUniformLocation(prog, 'u_tex'),
            u_texel: gl.getUniformLocation(prog, 'u_texel'),
            u_srcSize: gl.getUniformLocation(prog, 'u_srcSize'),
            u_darken: gl.getUniformLocation(prog, 'u_darken'),
            u_thin: gl.getUniformLocation(prog, 'u_thin'),
            u_sharp: gl.getUniformLocation(prog, 'u_sharp'),
            u_vibrance: gl.getUniformLocation(prog, 'u_vibrance'),
        };
    }

    _createTexture() {
        const gl = this.gl;
        const tex = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, tex);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
        return tex;
    }

    _ensureFbos(w, h) {
        if (this.fboW === w && this.fboH === h && this.fboA && this.fboB) return;
        const gl = this.gl;

        if (this.fboA) gl.deleteFramebuffer(this.fboA);
        if (this.texA) gl.deleteTexture(this.texA);
        if (this.fboB) gl.deleteFramebuffer(this.fboB);
        if (this.texB) gl.deleteTexture(this.texB);

        const make = () => {
            const tex = this._createTexture();
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
            const fbo = gl.createFramebuffer();
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbo);
            gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, tex, 0);
            return { fbo, tex };
        };

        const a = make();
        const b = make();
        gl.bindFramebuffer(gl.FRAMEBUFFER, null);

        this.fboA = a.fbo;
        this.texA = a.tex;
        this.fboB = b.fbo;
        this.texB = b.tex;
        this.fboW = w;
        this.fboH = h;
    }

    _syncCanvasSize(srcW, srcH) {
        if (!this.canvas || !srcW || !srcH) return;
        const rect = this.canvas.getBoundingClientRect();
        const isMobile = this.isMobile;
        const maxDpr = isMobile ? 1.15 : 2.0;
        const dpr = Math.min(window.devicePixelRatio || 1, maxDpr);

        const isHq = this.preset === 'hq' && !this.downgradedFromHq;
        const maxW = isMobile ? 1280 : (isHq ? 2560 : 1920);
        const maxH = isMobile ? 720 : (isHq ? 1440 : 1080);

        // Compute contained display box matching video aspect ratio
        const boxW = Math.max(320, Math.round((rect.width || srcW) * dpr * this.scaleFactor));
        const boxH = Math.max(180, Math.round((rect.height || srcH) * dpr * this.scaleFactor));
        const aspect = srcW / srcH;

        let targetW = boxW;
        let targetH = Math.round(targetW / aspect);
        if (targetH > boxH) {
            targetH = boxH;
            targetW = Math.round(targetH * aspect);
        }

        // Upscale low-res (360p/480p) sources on desktop so sub-pixel CAS stays crisp;
        // on mobile keep native display box to prevent thermal throttling & fill-rate lag.
        const minUpscale = (!isMobile && srcH <= 540) ? (isHq ? 1.5 : 1.25) : 1.0;
        const minW = Math.round(srcW * minUpscale);
        const minH = Math.round(srcH * minUpscale);
        targetW = Math.max(targetW, Math.min(minW, maxW));
        targetH = Math.max(targetH, Math.min(minH, maxH));

        if (targetW > maxW) {
            targetW = maxW;
            targetH = Math.round(targetW / aspect);
        }
        if (targetH > maxH) {
            targetH = maxH;
            targetW = Math.round(targetH * aspect);
        }

        targetW = Math.max(2, targetW);
        targetH = Math.max(2, targetH);

        if (this.canvas.width !== targetW || this.canvas.height !== targetH) {
            this.canvas.width = targetW;
            this.canvas.height = targetH;
        }
    }

    _bindQuad(progInfo) {
        const gl = this.gl;
        gl.useProgram(progInfo.program);
        gl.bindBuffer(gl.ARRAY_BUFFER, this.quadBuf);
        gl.enableVertexAttribArray(progInfo.a_pos);
        gl.vertexAttribPointer(progInfo.a_pos, 2, gl.FLOAT, false, 0, 0);
    }

    /**
     * Render a single frame from a video or image/canvas source.
     * Passing `sourceOverride` allows unit/visual verification on static frames.
     */
    renderSingleFrame(sourceOverride = null) {
        if (!this.running || this.contextLost || this.corsBlocked) return false;
        const src = sourceOverride || this.video;
        if (!src) return false;

        let srcW = 0;
        let srcH = 0;
        if (src instanceof HTMLVideoElement) {
            if (src.readyState < 2 || !src.videoWidth || !src.videoHeight) return false;
            srcW = src.videoWidth;
            srcH = src.videoHeight;
        } else {
            srcW = src.naturalWidth || src.width || 0;
            srcH = src.naturalHeight || src.height || 0;
            if (!srcW || !srcH) return false;
        }

        if (!this._initGl()) {
            this.stop();
            if (this.onFallback) this.onFallback('webgl');
            return false;
        }

        const gl = this.gl;
        this._syncCanvasSize(srcW, srcH);

        // Upload current frame into srcTex (flip Y so WebGL origin matches video top-left)
        gl.activeTexture(gl.TEXTURE0);
        gl.bindTexture(gl.TEXTURE_2D, this.srcTex);
        gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true);
        try {
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, src);
        } catch (err) {
            this.corsBlocked = true;
            this.stop();
            if (this.onFallback) this.onFallback('cors');
            return false;
        }

        const isHq = this.preset === 'hq' && !this.downgradedFromHq;

        if (this.isMobile && this.progMobileCas) {
            // Single-pass mobile fused CAS + gentle ink darken directly to screen (zero FBO switches)
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
            gl.viewport(0, 0, this.canvas.width, this.canvas.height);
            this._bindQuad(this.progMobileCas);
            gl.uniform1i(this.progMobileCas.u_tex, 0);
            gl.uniform2f(this.progMobileCas.u_texel, 1.0 / srcW, 1.0 / srcH);
            gl.uniform1f(this.progMobileCas.u_darken, isHq ? 1.25 : 0.95);
            gl.uniform1f(this.progMobileCas.u_sharp, isHq ? 0.21 : 0.17);
            gl.uniform1f(this.progMobileCas.u_vibrance, isHq ? 0.06 : 0.04);
            gl.drawArrays(gl.TRIANGLES, 0, 6);
        } else {
            // Keep source-res FBOs at native video dims (capped at 1280x720)
            let fboW = srcW;
            let fboH = srcH;
            if (fboW > 1280) {
                fboH = Math.round((fboH * 1280) / fboW);
                fboW = 1280;
            }
            if (fboH > 720) {
                fboW = Math.round((fboW * 720) / fboH);
                fboH = 720;
            }

            this._ensureFbos(Math.max(2, fboW), Math.max(2, fboH));

            // Pass 1: Source-res Anime4K DarkenLines + ThinLines -> fboA
            gl.bindFramebuffer(gl.FRAMEBUFFER, this.fboA);
            gl.viewport(0, 0, this.fboW, this.fboH);
            this._bindQuad(this.progThin);
            gl.uniform1i(this.progThin.u_tex, 0);
            gl.uniform2f(this.progThin.u_texel, 1.0 / this.fboW, 1.0 / this.fboH);
            gl.uniform1f(this.progThin.u_darken, isHq ? 1.55 : 1.25);
            gl.uniform1f(this.progThin.u_thin, isHq ? 0.34 : 0.26);
            gl.drawArrays(gl.TRIANGLES, 0, 6);

            let finalInputTex = this.texA;

            // Pass 2 (HQ only): Second ping-pong ThinLines pass -> fboB
            if (isHq) {
                gl.bindFramebuffer(gl.FRAMEBUFFER, this.fboB);
                gl.viewport(0, 0, this.fboW, this.fboH);
                gl.bindTexture(gl.TEXTURE_2D, this.texA);
                gl.uniform1f(this.progThin.u_darken, 0.85);
                gl.uniform1f(this.progThin.u_thin, 0.28);
                gl.drawArrays(gl.TRIANGLES, 0, 6);
                finalInputTex = this.texB;
            }

            // Final pass: Display-res sharp resample + FidelityFX CAS + anti-ringing clamp -> screen
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
            gl.viewport(0, 0, this.canvas.width, this.canvas.height);
            gl.bindTexture(gl.TEXTURE_2D, finalInputTex);
            this._bindQuad(this.progCas);
            gl.uniform1i(this.progCas.u_tex, 0);
            gl.uniform2f(this.progCas.u_srcSize, this.fboW, this.fboH);
            gl.uniform2f(this.progCas.u_texel, 1.0 / this.fboW, 1.0 / this.fboH);
            gl.uniform1f(this.progCas.u_sharp, isHq ? 0.22 : 0.19);
            gl.uniform1f(this.progCas.u_vibrance, isHq ? 0.08 : 0.05);
            gl.drawArrays(gl.TRIANGLES, 0, 6);
        }

        if (!this.hasDrawn) {
            this.hasDrawn = true;
            if (this.onActiveChange) this.onActiveChange(true);
        }

        // Real GPU / playback frame-rate watchdog: detects real mobile GPU drops
        // (unlike CPU-only gl.drawArrays timing which misses async GPU stalls).
        if (!sourceOverride && src instanceof HTMLVideoElement && !src.paused && src.readyState >= 3
            && Math.abs((src.playbackRate || 1) - 1) < 0.05) {
            const now = performance.now();
            const q = typeof src.getVideoPlaybackQuality === 'function' ? src.getVideoPlaybackQuality() : null;
            const curDropped = q ? (q.droppedVideoFrames || 0) : 0;
            if (!this.windowStartTs) {
                this.windowStartTs = now;
                this.windowFrames = 1;
                this.windowStartDropped = curDropped;
            } else {
                this.windowFrames++;
                const elapsed = now - this.windowStartTs;
                if (elapsed >= 2200) {
                    const effFps = (this.windowFrames * 1000) / elapsed;
                    const droppedDelta = Math.max(0, curDropped - this.windowStartDropped);
                    const dropRatio = droppedDelta / Math.max(1, this.windowFrames + droppedDelta);
                    this.windowStartTs = now;
                    this.windowFrames = 0;
                    this.windowStartDropped = curDropped;

                    if (effFps < 16 || dropRatio > 0.22) {
                        if (this.watchdogStage === 0) {
                            this.watchdogStage = 1;
                            this.downgradedFromHq = true;
                            this.scaleFactor = 0.75;
                        } else {
                            this.stop();
                            if (this.onFallback) this.onFallback('perf');
                            return false;
                        }
                    }
                }
            }
        } else {
            this.windowStartTs = 0;
            this.windowFrames = 0;
        }

        return true;
    }

    _cancelLoop() {
        if (this.vfcId !== null && this.video && typeof this.video.cancelVideoFrameCallback === 'function') {
            try { this.video.cancelVideoFrameCallback(this.vfcId); } catch (e) {}
            this.vfcId = null;
        }
        if (this.rafId !== null) {
            cancelAnimationFrame(this.rafId);
            this.rafId = null;
        }
    }

    _scheduleNext() {
        if (!this.running || document.hidden || this.corsBlocked || this.contextLost) return;
        this._cancelLoop();

        if (this.video && typeof this.video.requestVideoFrameCallback === 'function') {
            this.vfcId = this.video.requestVideoFrameCallback(() => {
                this.vfcId = null;
                if (!this.running) return;
                this.renderSingleFrame();
                this._scheduleNext();
            });
            return;
        }

        const tick = () => {
            this.rafId = null;
            if (!this.running || document.hidden) return;
            if (this.video && !this.video.paused && this.video.readyState >= 2) {
                const ct = this.video.currentTime;
                if (ct !== this.lastVideoTime) {
                    this.lastVideoTime = ct;
                    this.renderSingleFrame();
                }
            }
            this.rafId = requestAnimationFrame(tick);
        };
        this.rafId = requestAnimationFrame(tick);
    }

    start(preset = 'fast') {
        this.preset = preset === 'hq' ? 'hq' : 'fast';
        this.downgradedFromHq = false;
        this.scaleFactor = 1.0;
        this.watchdogStage = 0;
        this.windowStartTs = 0;
        this.windowFrames = 0;
        this.windowStartDropped = 0;

        if (this.corsBlocked) {
            if (this.onFallback) this.onFallback('cors');
            return false;
        }

        if (!this._initGl()) {
            if (this.onFallback) this.onFallback('webgl');
            return false;
        }

        this.running = true;
        document.removeEventListener('visibilitychange', this._boundVisibility);
        document.addEventListener('visibilitychange', this._boundVisibility);

        // Draw current frame immediately (so switching presets while paused updates at once)
        this.renderSingleFrame();
        this._scheduleNext();
        return true;
    }

    stop() {
        this.running = false;
        this._cancelLoop();
        document.removeEventListener('visibilitychange', this._boundVisibility);
        if (this.hasDrawn) {
            this.hasDrawn = false;
            if (this.onActiveChange) this.onActiveChange(false);
        }
    }

    destroy() {
        this.stop();
        if (this.canvas) {
            this.canvas.removeEventListener('webglcontextlost', this._boundContextLost);
        }
        const gl = this.gl;
        if (gl) {
            if (this.fboA) gl.deleteFramebuffer(this.fboA);
            if (this.texA) gl.deleteTexture(this.texA);
            if (this.fboB) gl.deleteFramebuffer(this.fboB);
            if (this.texB) gl.deleteTexture(this.texB);
            if (this.srcTex) gl.deleteTexture(this.srcTex);
            if (this.quadBuf) gl.deleteBuffer(this.quadBuf);
            if (this.progThin) gl.deleteProgram(this.progThin.program);
            if (this.progCas) gl.deleteProgram(this.progCas.program);
            if (this.progMobileCas) gl.deleteProgram(this.progMobileCas.program);
        }
        this.gl = null;
        this.fboA = this.fboB = null;
        this.texA = this.texB = this.srcTex = null;
        this.quadBuf = this.progThin = this.progCas = this.progMobileCas = null;
        this.fboW = this.fboH = 0;
    }
}
