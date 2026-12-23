/*
 * The 3D scene on the home page: a QR standee on a shop counter, a phone
 * and five gold stars. Real geometry with light, reflections and shadow,
 * drawn with WebGL directly, so no 3D library has to be downloaded.
 *
 * The page never waits for this file. A still picture of the same scene
 * is part of the page; this replaces it once everything else is loaded,
 * and only when the phone can do it. See app/views/partials/scene3d.php.
 */
(function () {
  'use strict';

  /* ------------------------------------------------ small matrix maths */
  function mul(a, b) {
    var o = new Float32Array(16);
    for (var c = 0; c < 4; c++) for (var r = 0; r < 4; r++) {
      o[c * 4 + r] = a[r] * b[c * 4] + a[4 + r] * b[c * 4 + 1] + a[8 + r] * b[c * 4 + 2] + a[12 + r] * b[c * 4 + 3];
    }
    return o;
  }
  function move(x, y, z) { return new Float32Array([1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1]); }
  function size(s) { return new Float32Array([s, 0, 0, 0, 0, s, 0, 0, 0, 0, s, 0, 0, 0, 0, 1]); }
  function turnX(a) { var c = Math.cos(a), s = Math.sin(a); return new Float32Array([1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]); }
  function turnY(a) { var c = Math.cos(a), s = Math.sin(a); return new Float32Array([c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]); }
  function turnZ(a) { var c = Math.cos(a), s = Math.sin(a); return new Float32Array([c, s, 0, 0, -s, c, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1]); }
  function chain() { var m = arguments[0]; for (var i = 1; i < arguments.length; i++) m = mul(m, arguments[i]); return m; }
  function perspective(fov, aspect, near, far) {
    var f = 1 / Math.tan(fov / 2);
    return new Float32Array([f / aspect, 0, 0, 0, 0, f, 0, 0, 0, 0, (far + near) / (near - far), -1, 0, 0, 2 * far * near / (near - far), 0]);
  }
  function unit(v) { var l = Math.hypot(v[0], v[1], v[2]) || 1; return [v[0] / l, v[1] / l, v[2] / l]; }
  function cross(a, b) { return [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]]; }
  function lookAt(eye, at) {
    var z = unit([eye[0] - at[0], eye[1] - at[1], eye[2] - at[2]]), x = unit(cross([0, 1, 0], z)), y = cross(z, x);
    return new Float32Array([x[0], y[0], z[0], 0, x[1], y[1], z[1], 0, x[2], y[2], z[2], 0,
      -(x[0] * eye[0] + x[1] * eye[1] + x[2] * eye[2]), -(y[0] * eye[0] + y[1] * eye[1] + y[2] * eye[2]), -(z[0] * eye[0] + z[1] * eye[1] + z[2] * eye[2]), 1]);
  }

  /* --------------------------------------------------------- the shapes */
  // A flat outline with rounded corners; every corner has its own radius.
  function outline(corners, radius, steps) {
    var out = [], n = corners.length;
    for (var i = 0; i < n; i++) {
      var p = corners[i], a = corners[(i + n - 1) % n], b = corners[(i + 1) % n];
      var u = unit([a[0] - p[0], a[1] - p[1], 0]), v = unit([b[0] - p[0], b[1] - p[1], 0]);
      var r = typeof radius === 'number' ? radius : radius[i % radius.length];
      var s = [p[0] + u[0] * r, p[1] + u[1] * r], e = [p[0] + v[0] * r, p[1] + v[1] * r];
      for (var k = 0; k <= steps; k++) {
        var t = k / steps, w = 1 - t;
        out.push([w * w * s[0] + 2 * w * t * p[0] + t * t * e[0], w * w * s[1] + 2 * w * t * p[1] + t * t * e[1]]);
      }
    }
    return out;
  }
  function rectangle(w, h, r) { w /= 2; h /= 2; return outline([[-w, -h], [w, -h], [w, h], [-w, h]], r, 6); }
  function starOutline(R, r) {
    var c = [];
    for (var i = 0; i < 10; i++) { var a = Math.PI / 2 + i * Math.PI / 5, q = i % 2 ? r : R; c.push([Math.cos(a) * q, Math.sin(a) * q]); }
    return outline(c, [R * 0.17, R * 0.1], 5);
  }

  function Builder() { this.v = []; this.i = []; }
  Builder.prototype.point = function (p, n, uv) { this.v.push(p[0], p[1], p[2], n[0], n[1], n[2], uv[0], uv[1]); return this.v.length / 8 - 1; };
  Builder.prototype.strip = function (a, b, count) {
    for (var k = 0; k < count; k++) { var m = (k + 1) % count; this.i.push(a + k, b + k, a + m, a + m, b + k, b + m); }
  };

  // Push an outline into depth, with a rounded edge. "puff" swells the
  // front and back like a cushion (the stars).
  function solid(shape, depth, edge, puff) {
    var b = new Builder(), n = shape.length, half = depth / 2, x0 = 1e9, x1 = -1e9, y0 = 1e9, y1 = -1e9, normal = [], k;
    for (k = 0; k < n; k++) {
      var p = shape[(k + n - 1) % n], q = shape[(k + 1) % n], d = unit([q[0] - p[0], q[1] - p[1], 0]);
      normal.push([d[1], -d[0]]);
      x0 = Math.min(x0, shape[k][0]); x1 = Math.max(x1, shape[k][0]); y0 = Math.min(y0, shape[k][1]); y1 = Math.max(y1, shape[k][1]);
    }
    function uv(x, y) { return [(x - x0) / (x1 - x0), 1 - (y - y0) / (y1 - y0)]; }
    function ring(inset, z, side, up) {
      var start = b.v.length / 8;
      for (var j = 0; j < n; j++) {
        var x = shape[j][0] - normal[j][0] * inset, y = shape[j][1] - normal[j][1] * inset;
        b.point([x, y, z], [normal[j][0] * side, normal[j][1] * side, up], uv(x, y));
      }
      return start;
    }
    var STEPS = 5, last = -1, s, a, at;
    for (s = 0; s <= STEPS; s++) { a = -Math.PI / 2 + s / STEPS * Math.PI / 2; at = ring(edge * (1 - Math.cos(a)), -half + edge + edge * Math.sin(a), Math.cos(a), Math.sin(a)); if (last >= 0) b.strip(at, last, n); last = at; }
    for (s = 0; s <= STEPS; s++) { a = s / STEPS * Math.PI / 2; at = ring(edge * (1 - Math.cos(a)), half - edge + edge * Math.sin(a), Math.cos(a), Math.sin(a)); b.strip(at, last, n); last = at; }
    [1, -1].forEach(function (dir) {
      var rings = puff ? 7 : 1, prev = -1, r, j;
      for (r = 0; r < rings; r++) {
        var t = r / rings, z = half + (puff || 0) * Math.sin(t * Math.PI / 2), start = b.v.length / 8;
        for (j = 0; j < n; j++) {
          var ex = shape[j][0] - normal[j][0] * edge, ey = shape[j][1] - normal[j][1] * edge, len = Math.hypot(ex, ey);
          var slope = puff ? puff * Math.cos(t * Math.PI / 2) * Math.PI / 2 / len : 0;
          var N = unit([ex / len * slope, ey / len * slope, 1]);
          b.point([ex * (1 - t), ey * (1 - t), z * dir], [N[0], N[1], N[2] * dir], uv(ex * (1 - t), ey * (1 - t)));
        }
        if (prev >= 0) { if (dir > 0) b.strip(start, prev, n); else b.strip(prev, start, n); }
        prev = start;
      }
      var c = b.point([0, 0, (half + (puff || 0)) * dir], [0, 0, dir], uv(0, 0));
      for (j = 0; j < n; j++) { var m = (j + 1) % n; if (dir > 0) b.i.push(c, prev + j, prev + m); else b.i.push(c, prev + m, prev + j); }
    });
    return b;
  }

  // A round body: the outline [radius, height] turned around the y axis.
  function turned(profile, sides) {
    var b = new Builder(), n = profile.length, last = -1;
    for (var k = 0; k < n; k++) {
      var p = profile[Math.max(0, k - 1)], q = profile[Math.min(n - 1, k + 1)], d = unit([q[0] - p[0], q[1] - p[1], 0]), start = b.v.length / 8;
      for (var j = 0; j < sides; j++) {
        var a = j / sides * Math.PI * 2, c = Math.cos(a), s = Math.sin(a);
        b.point([profile[k][0] * c, profile[k][1], -profile[k][0] * s], [d[1] * c, -d[0], -d[1] * s], [0.5 + c * profile[k][0] / 4, 0.5 + s * profile[k][0] / 4]);
      }
      if (last >= 0) b.strip(start, last, sides);
      last = start;
    }
    return b;
  }
  function disc(radius, height, edge) {
    var p = [[0.001, 0], [radius - edge, 0]], s, a;
    for (s = 1; s <= 6; s++) { a = -Math.PI / 2 + s / 6 * Math.PI / 2; p.push([radius - edge + edge * Math.cos(a), edge + edge * Math.sin(a)]); }
    for (s = 0; s <= 6; s++) { a = s / 6 * Math.PI / 2; p.push([radius - edge + edge * Math.cos(a), height - edge + edge * Math.sin(a)]); }
    p.push([radius * 0.5, height], [0.001, height]);
    return turned(p, 96);
  }

  /* -------------------------------------------------------- the shaders */
  var VERTEX = 'attribute vec3 p,n;attribute vec2 t;uniform mat4 M,V,L;varying vec3 P,N;varying vec2 T;varying vec4 S;' +
    'void main(){vec4 w=M*vec4(p,1.);P=w.xyz;N=mat3(M)*n;T=t;S=L*w;gl_Position=V*w;}';
  var FRAGMENT = 'precision highp float;varying vec3 P,N;varying vec2 T;varying vec4 S;' +
    'uniform vec3 eye,sun,color;uniform float metal,rough,glow,useMap;uniform sampler2D map,shade;' +
    'float panel(vec3 d,vec3 c,vec2 h,float b){vec3 z=normalize(c),x=normalize(cross(vec3(0,1,0),z)),y=cross(z,x);float k=dot(d,z);' +
    'vec2 q=abs(vec2(dot(d,x),dot(d,y)))/max(k,.001);vec2 m=smoothstep(h+b,h-b,q);return k>0.?m.x*m.y:0.;}' +
    // The room: dark floor, bright ceiling, one large lamp, one strip, a warm wall.
    'vec3 room(vec3 d,float r){float b=.06+r*1.1;vec3 c=mix(vec3(.015,.075,.115),vec3(.34,.56,.68),smoothstep(-.35-r*.4,.9+r*.3,d.y));' +
    'c+=vec3(3.2,3.1,2.9)*panel(d,vec3(-.75,.75,.75),vec2(.55,.42),b)/(1.+r*1.6);' +
    'c+=vec3(1.7,1.9,2.1)*panel(d,vec3(1.,.25,.35),vec2(.16,.8),b)/(1.+r*1.2);' +
    'c+=vec3(1.1,.72,.2)*panel(d,vec3(.2,.1,-1.),vec2(1.1,.5),b*1.3)/(1.+r);return c;}' +
    'float unpack(vec4 c){return dot(c,vec4(1.,1./255.,1./65025.,1./16581375.));}' +
    'float shadow(float k){vec3 s=S.xyz/S.w*.5+.5;if(s.x<0.||s.x>1.||s.y<0.||s.y>1.)return 1.;float a=fract(sin(dot(gl_FragCoord.xy,vec2(12.9898,78.233)))*43758.5453)*6.283,o=0.;' +
    'mat2 R=mat2(cos(a),sin(a),-sin(a),cos(a));for(int i=0;i<12;i++){float f=float(i),q=sqrt((f+.5)/12.)*.011,g=f*2.39996;' +
    'o+=step(s.z-.004-.006*(1.-k),unpack(texture2D(shade,s.xy+R*vec2(cos(g),sin(g))*q)));}return o/12.;}' +
    'void main(){vec3 n=normalize(N),v=normalize(eye-P),b=color;float g=glow;if(useMap>.5&&T.x>=0.){vec4 m=texture2D(map,T);b=mix(b,pow(m.rgb,vec3(2.2)),m.a);}' +
    'float nv=max(dot(n,v),.001),nl=max(dot(n,sun),0.),s=nl>0.?shadow(nl):0.;vec3 f0=mix(vec3(.04),b,metal),dif=b*(1.-metal);' +
    'vec3 h=normalize(v+sun);float a=rough*rough,nh=max(dot(n,h),0.),d=nh*nh*(a*a-1.)+1.,D=a*a/(3.1416*d*d),k=(rough+1.)*(rough+1.)/8.;' +
    'float G=1./((nv*(1.-k)+k)*(nl*(1.-k)+k)*4.);vec3 F=f0+(1.-f0)*pow(1.-max(dot(h,v),0.),5.);' +
    'vec3 c=(dif/3.1416+F*D*G)*nl*s*vec3(4.6,4.4,4.1);' +
    'float sky=n.y*.5+.5,ao=mix(.62,1.,s);c+=dif*mix(vec3(.05,.12,.16),vec3(.62,.74,.8),sky)*ao;' +
    'vec4 e=rough*vec4(-1.,-.0275,-.572,.022)+vec4(1.,.0425,1.04,-.04);float q=min(e.x*e.x,exp2(-9.28*nv))*e.x+e.y;vec2 w=vec2(-1.04,1.04)*q+e.zw;' +
    // Gold under a blue ceiling turns olive green, so metal sees a warm room.
    'vec3 m=room(reflect(-v,n),rough);m=mix(m,vec3(dot(m,vec3(.33)))*vec3(1.75,1.5,1.15),step(.9,metal));' +
    'c+=m*(f0*w.x+w.y)*mix(.55,1.,s);c=mix(c,b*1.25,g);' +
    'c=(c*(2.51*c+.03))/(c*(2.43*c+.59)+.14);gl_FragColor=vec4(pow(clamp(c,0.,1.),vec3(1./2.2)),1.);}';
  var DEPTH_V = 'attribute vec3 p;uniform mat4 M,L;void main(){gl_Position=L*M*vec4(p,1.);}';
  var DEPTH_F = 'precision highp float;void main(){vec4 e=fract(gl_FragCoord.z*vec4(1.,255.,65025.,16581375.));e-=e.yzww*vec4(1./255.,1./255.,1./255.,0.);gl_FragColor=e;}';

  function program(gl, vs, fs) {
    var pr = gl.createProgram();
    [[gl.VERTEX_SHADER, vs], [gl.FRAGMENT_SHADER, fs]].forEach(function (x) {
      var s = gl.createShader(x[0]); gl.shaderSource(s, x[1]); gl.compileShader(s); gl.attachShader(pr, s);
    });
    gl.bindAttribLocation(pr, 0, 'p'); gl.bindAttribLocation(pr, 1, 'n'); gl.bindAttribLocation(pr, 2, 't');
    gl.linkProgram(pr);
    return { id: pr, u: null };
  }
  // Asking for the result makes the page wait for the graphics driver, so
  // that is done last, when it has long finished in the background.
  function finish(gl, pr) {
    if (!gl.getProgramParameter(pr.id, gl.LINK_STATUS)) throw new Error('The 3D shaders do not work here');
    pr.u = {};
    for (var i = gl.getProgramParameter(pr.id, gl.ACTIVE_UNIFORMS) - 1; i >= 0; i--) { var name = gl.getActiveUniform(pr.id, i).name; pr.u[name] = gl.getUniformLocation(pr.id, name); }
  }

  /* ------------------------------------------------------- the renderer */
  function Stage(canvas, options) {
    var gl = canvas.getContext('webgl', { alpha: true, antialias: true, premultipliedAlpha: true, preserveDrawingBuffer: !!options.keep, powerPreference: 'low-power',
      // Without a graphics chip the still picture stays: smooth beats 3D.
      failIfMajorPerformanceCaveat: !options.keep });
    if (!gl) throw new Error('no webgl');
    this.gl = gl; this.canvas = canvas; this.parts = []; this.o = options;
    this.main = program(gl, VERTEX, FRAGMENT); this.depth = program(gl, DEPTH_V, DEPTH_F);
    var tex = gl.createTexture(), S = this.S = 1024;
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, S, S, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
    [gl.TEXTURE_MIN_FILTER, gl.TEXTURE_MAG_FILTER].forEach(function (k) { gl.texParameteri(gl.TEXTURE_2D, k, gl.NEAREST); });
    [gl.TEXTURE_WRAP_S, gl.TEXTURE_WRAP_T].forEach(function (k) { gl.texParameteri(gl.TEXTURE_2D, k, gl.CLAMP_TO_EDGE); });
    var rb = gl.createRenderbuffer(); gl.bindRenderbuffer(gl.RENDERBUFFER, rb); gl.renderbufferStorage(gl.RENDERBUFFER, gl.DEPTH_COMPONENT16, S, S);
    this.fb = gl.createFramebuffer(); gl.bindFramebuffer(gl.FRAMEBUFFER, this.fb);
    gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, tex, 0);
    gl.framebufferRenderbuffer(gl.FRAMEBUFFER, gl.DEPTH_ATTACHMENT, gl.RENDERBUFFER, rb);
    this.shade = tex;
    gl.enable(gl.DEPTH_TEST); gl.enable(gl.CULL_FACE); gl.clearColor(0, 0, 0, 0);
    [0, 1, 2].forEach(function (k) { gl.enableVertexAttribArray(k); });
    this.sun = unit([-0.5, 0.95, 0.85]);
    var R = 3.1, l = lookAt([this.sun[0] * 8, this.sun[1] * 8 + 1, this.sun[2] * 8], [0, 1, 0]);
    this.light = mul(new Float32Array([1 / R, 0, 0, 0, 0, 1 / R, 0, 0, 0, 0, -2 / 15, 0, 0, 0, -17 / 15, 1]), l);
  }
  Stage.prototype.add = function (shape, look, place) {
    var gl = this.gl, v = gl.createBuffer(), i = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, v); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(shape.v), gl.STATIC_DRAW);
    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, i); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(shape.i), gl.STATIC_DRAW);
    var part = { v: v, i: i, n: shape.i.length, look: look, place: place, tex: null };
    if (look.map) {
      part.tex = gl.createTexture(); gl.bindTexture(gl.TEXTURE_2D, part.tex);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, look.map);
      gl.generateMipmap(gl.TEXTURE_2D); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
      var x = gl.getExtension('EXT_texture_filter_anisotropic'); if (x) gl.texParameteri(gl.TEXTURE_2D, x.TEXTURE_MAX_ANISOTROPY_EXT, 8);
    }
    this.parts.push(part); return part;
  };
  Stage.prototype.resize = function () {
    var box = this.canvas.getBoundingClientRect(), r = Math.min(window.devicePixelRatio || 1, this.o.sharp || 2);
    var w = Math.max(1, Math.round(box.width * r)), h = Math.max(1, Math.round(box.height * r));
    if (this.canvas.width !== w || this.canvas.height !== h) { this.canvas.width = w; this.canvas.height = h; }
  };
  Stage.prototype.draw = function (yaw, pitch, time) {
    if (!this.main.u) { finish(this.gl, this.main); finish(this.gl, this.depth); }
    var gl = this.gl, me = this, W = this.canvas.width, H = this.canvas.height, root = mul(turnX(pitch), turnY(yaw));
    var at = this.o.at || [0, 1.3, 0], eye = this.o.eye || [0, 2.15, 9.4];
    // The stars hang high up; their shadows would look like stains on the card.
    function run(pr, each) {
      gl.useProgram(pr.id);
      me.parts.forEach(function (p) {
        if (!each && p.look.light) return;
        gl.bindBuffer(gl.ARRAY_BUFFER, p.v); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, p.i);
        [[0, 3, 0], [1, 3, 12], [2, 2, 24]].forEach(function (a) { gl.vertexAttribPointer(a[0], a[1], gl.FLOAT, false, 32, a[2]); });
        gl.uniformMatrix4fv(pr.u.M, false, mul(root, typeof p.place === 'function' ? p.place(time) : p.place)); gl.uniformMatrix4fv(pr.u.L, false, me.light);
        if (each) each(p, pr.u);
        gl.drawElements(gl.TRIANGLES, p.n, gl.UNSIGNED_SHORT, 0);
      });
    }
    gl.bindFramebuffer(gl.FRAMEBUFFER, this.fb); gl.viewport(0, 0, this.S, this.S); gl.clearColor(1, 1, 1, 1); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    run(this.depth);
    gl.bindFramebuffer(gl.FRAMEBUFFER, null); gl.viewport(0, 0, W, H); gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    var view = mul(perspective(this.o.fov || 0.5, W / H, 1, 40), lookAt(eye, at));
    run(this.main, function (p, u) {
      var k = p.look;
      gl.uniformMatrix4fv(u.V, false, view); gl.uniform3fv(u.eye, eye); gl.uniform3fv(u.sun, me.sun); gl.uniform3fv(u.color, k.color);
      gl.uniform1f(u.metal, k.metal || 0); gl.uniform1f(u.rough, k.rough || 0.5); gl.uniform1f(u.glow, k.glow || 0); gl.uniform1f(u.useMap, p.tex ? 1 : 0);
      gl.activeTexture(gl.TEXTURE1); gl.bindTexture(gl.TEXTURE_2D, me.shade); gl.uniform1i(u.shade, 1);
      gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, p.tex); gl.uniform1i(u.map, 0);
    });
  };

  /* ------------------------------------------- what is printed on things */
  // Colours as they come out of a paint pot; the shader works in linear light.
  function paint(hex) { return [1, 3, 5].map(function (k) { return Math.pow(parseInt(hex.substr(k, 2), 16) / 255, 2.2); }); }
  // Drawn at w x h, stored at the next power of two: WebGL needs that to
  // keep small print sharp when it is seen from far away.
  function sheet(w, h, draw) {
    var c = document.createElement('canvas'), g = c.getContext('2d'), up = function (n) { return Math.pow(2, Math.ceil(Math.log(n) / Math.LN2)); };
    c.width = up(w); c.height = up(h); g.scale(c.width / w, c.height / h); draw(g, w, h); return c;
  }
  function box(g, x, y, w, h, r) { g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r); g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath(); }
  function star(g, x, y, R) { g.beginPath(); for (var i = 0; i < 10; i++) { var a = -Math.PI / 2 + i * Math.PI / 5, q = i % 2 ? R * 0.45 : R; g.lineTo(x + Math.cos(a) * q, y + Math.sin(a) * q); } g.closePath(); g.fill(); }
  // A working QR code for the demo page: https://review.akdwk.in/demo.php
  var QR = 'fe977bfc1765106e9c24bb7526e5dba0a92ec11ef907faaaafe01e3e00b725625d2e39bc7ad1390db2b10d1468b506304d6b1f5b96faeb0a537287eb20d3af964baba5c0e8235cc445aa67fe0070747ffba8eb5053d519ba306fb5d4ecae6ead3e4b040a58afe86bd50';
  function qr(g, x, y, w) {
    var n = Math.sqrt(QR.length * 4) | 0, c = w / n, bit = 0;
    for (var i = 0; i < n * n; i++) { bit = parseInt(QR[i >> 2], 16) >> (3 - (i & 3)) & 1; if (bit) g.fillRect(x + (i % n) * c, y + ((i / n) | 0) * c, c + 0.6, c + 0.6); }
  }
  var DISPLAY = '700 {}px "Baloo Bhai 2",sans-serif', TEXT = '600 {}px "Hind Vadodara",sans-serif';
  function font(g, f, px) { g.font = f.replace('{}', px); }

  var prints = {
    standee: function () {
      return sheet(724, 1024, function (g, w, h) {
        g.fillStyle = '#fffdf6'; g.fillRect(0, 0, w, h);
        g.fillStyle = '#ffa000'; g.fillRect(0, 0, w, 196);
        g.fillStyle = '#00354f'; g.textAlign = 'center'; font(g, DISPLAY, 84); g.fillText('Your Shop', w / 2, 126);
        g.fillStyle = '#f0a000'; for (var i = 0; i < 5; i++) star(g, w / 2 + (i - 2) * 92, 262, 40);
        g.fillStyle = '#00354f'; box(g, 132, 332, 460, 460, 34); g.fill();
        g.fillStyle = '#fff'; box(g, 148, 348, 428, 428, 22); g.fill();
        g.fillStyle = '#00212f'; qr(g, 178, 378, 368);
        g.fillStyle = '#005f8f'; font(g, DISPLAY, 70); g.fillText('Scan and rate us', w / 2, 890);
        g.fillStyle = '#48626f'; font(g, TEXT, 36); g.fillText('No app needed', w / 2, 948);
      });
    },
    phone: function () {
      return sheet(400, 820, function (g, w, h) {
        g.fillStyle = '#eef6fa'; g.fillRect(0, 0, w, h);
        g.fillStyle = '#005f8f'; g.fillRect(0, 0, w, 196);
        g.fillStyle = '#fff'; font(g, DISPLAY, 46); g.fillText('Your Shop', 34, 122); g.fillStyle = '#c7e3f0'; font(g, TEXT, 25); g.fillText('How was your visit?', 34, 160);
        g.fillStyle = '#fff'; box(g, 24, 220, 352, 112, 24); g.fill(); g.fillStyle = '#ffa000'; for (var i = 0; i < 5; i++) star(g, 72 + i * 64, 278, 27);
        g.fillStyle = '#fff'; box(g, 24, 354, 352, 268, 24); g.fill(); g.fillStyle = '#00354f'; font(g, TEXT, 26); g.fillText('Your review', 50, 404);
        g.fillStyle = '#cfdfe8'; [292, 262, 300, 214].forEach(function (l, k) { box(g, 50, 434 + k * 42, l, 18, 9); g.fill(); });
        g.fillStyle = '#ffa000'; box(g, 24, 650, 352, 92, 26); g.fill(); g.fillStyle = '#00354f'; g.textAlign = 'center'; font(g, DISPLAY, 36); g.fillText('Post on Google', w / 2, 708);
      });
    },
    report: function () {
      return sheet(512, 384, function (g, w, h) {
        g.fillStyle = '#e5f8ea'; g.fillRect(0, 0, w, h);
        g.fillStyle = '#0b5a34'; font(g, DISPLAY, 58); g.fillText('Daily report', 48, 96);
        g.fillStyle = '#27a35c'; [96, 138, 112, 176, 200].forEach(function (b, k) { box(g, 48 + k * 86, 344 - b, 62, b, 12); g.fill(); });
      });
    }
  };

  var LOOK = {
    paper: { color: paint('#fffaf0'), rough: 0.42 }, gold: { color: [1, 0.56, 0.1], metal: 1, rough: 0.22, light: true },
    counter: { color: paint('#0a6f9f'), rough: 0.26 }, rim: { color: paint('#ff9a00'), rough: 0.3 },
    dark: { color: paint('#0c2230'), rough: 0.22, metal: 0.4 }, leaf: { color: paint('#25a35a'), rough: 0.35 }
  };
  function printed(look, map, glow) { return { color: look.color, rough: look.rough, metal: look.metal, glow: glow || 0, map: map }; }
  function plate(w, h, r) { return solid(rectangle(w, h, r), 0.012, 0.004); }

  /* --------------------------------------------------------- the scenes */
  // Each scene is a list of small steps. The page runs them one at a time,
  // so a tap never has to wait for the whole scene to be built.
  var scenes = {
    counter: function (s) {
      var lean = chain(move(-0.42, 0, -0.18), turnY(0.13), turnX(-0.1));
      var phone = function (t) { return chain(move(1.12, 1.02 + Math.sin(t * 1.1) * 0.045, 0.78), turnY(-0.3), turnZ(-0.085), turnX(-0.07)); };
      var report = function (t) { return chain(move(-1.42, 0.62 + Math.sin(t * 0.9 + 2) * 0.05, 0.98), turnY(0.42), turnZ(0.07)); };
      return [
        function () { s.add(disc(2.16, 0.2, 0.07), LOOK.rim, move(0, -0.42, 0)); },
        function () { s.add(disc(2.0, 0.26, 0.08), LOOK.counter, move(0, -0.26, 0)); },
        function () { s.add(solid(rectangle(1.86, 2.62, 0.13), 0.12, 0.045), LOOK.paper, mul(lean, move(0, 1.36, 0))); },
        function () { s.add(plate(1.74, 2.46, 0.09), printed(LOOK.paper, prints.standee()), mul(lean, move(0, 1.36, 0.063))); },
        function () { s.add(solid(rectangle(1.5, 0.2, 0.08), 0.62, 0.05), LOOK.rim, chain(move(-0.42, 0.1, -0.14), turnY(0.13))); },
        function () { s.add(solid(rectangle(0.92, 1.86, 0.16), 0.11, 0.045), LOOK.dark, phone); },
        function () { s.add(plate(0.84, 1.76, 0.12), printed(LOOK.dark, prints.phone(), 0.55), function (t) { return mul(phone(t), move(0, 0, 0.056)); }); },
        function () { s.add(solid(outline([[-0.42, -0.3], [-0.26, -0.3], [-0.34, -0.6], [0.12, -0.3], [0.42, -0.3], [0.42, 0.3], [-0.42, 0.3]], [0.13, 0.02, 0.07, 0.02, 0.13, 0.13, 0.13], 5), 0.13, 0.035), LOOK.leaf, report); },
        function () { s.add(plate(0.7, 0.5, 0.09), printed(LOOK.leaf, prints.report(), 0.35), function (t) { return mul(report(t), move(0, 0, 0.066)); }); },
        function () {
          var gold = solid(starOutline(0.36, 0.185), 0.11, 0.05, 0.09);
          [[-1.62, 2.18, 0.3, 0.92], [-1.0, 2.92, 0.1, 1.0], [-0.1, 3.2, 0.0, 1.16], [0.82, 2.96, 0.12, 1.0], [1.5, 2.36, 0.34, 0.92]].forEach(function (p, k) {
            s.add(gold, LOOK.gold, function (t) { return chain(move(p[0], p[1] + Math.sin(t * 1.3 + k * 0.8) * 0.05, p[2]), turnY(Math.sin(t * 0.8 + k) * 0.35 + (2 - k) * 0.1), turnZ((2 - k) * 0.13), size(p[3])); });
          });
        }
      ];
    }
  };

  /* ---------------------------------------------------- life on the page */
  function mount(holder) {
    var canvas = document.createElement('canvas'), stage;
    canvas.setAttribute('aria-hidden', 'true');
    holder.appendChild(canvas);
    var small = window.matchMedia('(max-width:760px)').matches;
    var steps, ready = false;
    try { stage = new Stage(canvas, { sharp: small ? 1.75 : 2 }); } catch (e) { canvas.remove(); return; }
    steps = scenes.counter(stage);

    var slow = 0, yaw = 0, pitch = 0, wantYaw = 0, wantPitch = 0, spin = 0, held = null, visible = true, last = 0, born = 0, dead = false;
    function frame(now) {
      if (dead) return;
      if (!visible || document.hidden) { last = 0; slow = 0; return; }
      requestAnimationFrame(frame);
      // Phones draw every second picture while nobody touches the scene.
      if (small && !held && now - last < 30) return;
      // A phone that cannot keep up gets a coarser picture, then a still one.
      if (last && now - last > 55) slow++; else if (slow) slow -= 0.25;
      if (slow > 24) {
        slow = 0;
        if (stage.o.sharp <= 0.8) { dead = true; holder.classList.remove('is-live'); canvas.remove(); return; }
        stage.o.sharp *= 0.7;
      }
      var step = Math.min(0.05, last ? (now - last) / 1000 : 0.016); last = now;
      if (!born) born = now;
      var t = (now - born) / 1000, ease = 1 - Math.pow(0.0025, step);
      if (!held) { wantYaw += spin * step; spin *= Math.pow(0.08, step); if (Math.abs(spin) < 0.05) wantYaw *= Math.pow(0.55, step); }
      yaw += (wantYaw + Math.sin(t * 0.45) * 0.16 * Math.min(1, t / 2) - yaw) * ease;
      pitch += (wantPitch - pitch) * ease;
      stage.resize();
      try { stage.draw(yaw, pitch, t); } catch (e) { dead = true; canvas.remove(); return; }
      if (!holder.classList.contains('is-live')) holder.classList.add('is-live');
    }
    canvas.addEventListener('webglcontextlost', function (e) { e.preventDefault(); dead = true; holder.classList.remove('is-live'); canvas.remove(); });

    if (window.matchMedia('(hover:hover)').matches) {
      window.addEventListener('pointermove', function (e) {
        if (held) return;
        var b = holder.getBoundingClientRect();
        if (spin < 0.05 && spin > -0.05) wantYaw = Math.max(-0.5, Math.min(0.5, (e.clientX - b.left - b.width / 2) / window.innerWidth * 0.9));
        wantPitch = Math.max(-0.08, Math.min(0.14, (e.clientY - b.top - b.height / 2) / window.innerHeight * 0.22));
      }, { passive: true });
    }
    canvas.addEventListener('pointerdown', function (e) { held = { x: e.clientX, y: e.clientY, at: e.timeStamp }; spin = 0; canvas.setPointerCapture(e.pointerId); });
    canvas.addEventListener('pointermove', function (e) {
      if (!held) return;
      var dx = (e.clientX - held.x) * 0.0085, dt = Math.max(8, e.timeStamp - held.at) / 1000;
      wantYaw += dx; spin = Math.max(-6, Math.min(6, spin * 0.6 + dx / dt * 0.4));
      wantPitch = Math.max(-0.1, Math.min(0.3, wantPitch + (e.clientY - held.y) * 0.002));
      held = { x: e.clientX, y: e.clientY, at: e.timeStamp };
    });
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (k) { canvas.addEventListener(k, function () { held = null; }); });

    function wake() { if (ready && visible && !document.hidden && !last && !dead) requestAnimationFrame(frame); }
    new IntersectionObserver(function (e) { visible = e[0].isIntersecting; wake(); }, { rootMargin: '60px' }).observe(holder);
    document.addEventListener('visibilitychange', wake);
    (function build() {
      if (steps.length) { steps.shift()(); setTimeout(build, 8); return; }
      ready = true; wake();
    })();
  }

  window.KrsScene = { Stage: Stage, scenes: scenes, mount: mount, kit: { solid: solid, disc: disc, rectangle: rectangle, outline: outline, starOutline: starOutline, chain: chain, move: move, turnX: turnX, turnY: turnY, turnZ: turnZ, size: size, paint: paint, sheet: sheet, box: box, star: star, qr: qr, plate: plate, printed: printed, LOOK: LOOK, font: font, DISPLAY: DISPLAY, TEXT: TEXT, turned: turned } };
  var holder = document.querySelector('[data-scene3d]');
  if (holder) {
    var ready = document.fonts && document.fonts.load ? Promise.all([document.fonts.load('700 40px "Baloo Bhai 2"'), document.fonts.load('600 30px "Hind Vadodara"')]) : Promise.resolve();
    ready.catch(function () {}).then(function () { mount(holder); });
  }
})();
