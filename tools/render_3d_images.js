/*
 * Renders the still 3D pictures of the site with public/assets/scene3d.js:
 * the picture that stands in for the live scene, and the small object in
 * front of every group of functions. Run it again after changing a scene.
 *
 *   php -S 127.0.0.1:8099 -t public &
 *   node tools/render_3d_images.js http://127.0.0.1:8099 public/assets/3d
 *
 * Needs Playwright with Chromium. Not used by the website itself.
 */
const { chromium } = require('playwright');
const fs = require('fs');
const [, , base, out] = process.argv;

// Each small scene is a function that runs inside the page.
const objects = {
  qr: (s, k) => {
    const card = k.sheet(512, 512, (g, w) => { g.fillStyle = '#fffdf6'; g.fillRect(0, 0, w, w); g.fillStyle = '#00354f'; k.qr(g, 56, 56, 400); });
    const at = k.chain(k.move(0, 1.42, 0), k.turnY(-0.45), k.turnX(-0.16), k.turnZ(0.05));
    s.add(k.solid(k.rectangle(2.3, 2.3, 0.3), 0.42, 0.13), k.LOOK.rim, at);
    s.add(k.plate(1.98, 1.98, 0.16), k.printed(k.LOOK.paper, card), k.chain(at, k.move(0, 0, 0.215)));
  },
  review: (s, k) => {
    const lines = k.sheet(512, 256, (g, w, h) => { g.fillStyle = '#fffdf6'; g.fillRect(0, 0, w, h); g.fillStyle = '#ffa000'; for (let i = 0; i < 5; i++) k.star(g, 76 + i * 90, 84, 38); g.fillStyle = '#b9d3e0'; k.box(g, 44, 150, 420, 24, 12); g.fill(); k.box(g, 44, 196, 300, 24, 12); g.fill(); });
    const at = k.chain(k.move(-0.1, 1.45, 0), k.turnY(0.4), k.turnX(-0.08));
    s.add(k.solid(k.outline([[-1.35, -0.72], [-0.85, -0.72], [-1.05, -1.5], [0.2, -0.72], [1.35, -0.72], [1.35, 0.82], [-1.35, 0.82]], [0.32, 0.05, 0.2, 0.05, 0.32, 0.32, 0.32], 6), 0.42, 0.1), k.LOOK.counter, at);
    s.add(k.plate(2.3, 1.15, 0.18), k.printed(k.LOOK.paper, lines), k.chain(at, k.move(0, 0.05, 0.215)));
    s.add(k.solid(k.starOutline(0.62, 0.32), 0.2, 0.09, 0.15), k.LOOK.gold, k.chain(k.move(1.15, 2.42, 0.55), k.turnY(-0.35), k.turnZ(-0.22)));
  },
  chat: (s, k) => {
    const tick = k.sheet(512, 512, (g, w) => { g.fillStyle = '#25a35a'; g.fillRect(0, 0, w, w); g.strokeStyle = '#fff'; g.lineWidth = 62; g.lineCap = g.lineJoin = 'round'; g.beginPath(); g.moveTo(130, 268); g.lineTo(222, 360); g.lineTo(388, 168); g.stroke(); });
    const at = k.chain(k.move(0, 1.42, 0), k.turnY(-0.38), k.turnX(-0.08), k.turnZ(-0.05));
    s.add(k.solid(k.rectangle(1.62, 2.72, 0.32), 0.3, 0.11), k.LOOK.dark, at);
    s.add(k.plate(1.42, 2.46, 0.22), k.printed(k.LOOK.paper, k.sheet(256, 512, (g, w, h) => { g.fillStyle = '#e8f6ec'; g.fillRect(0, 0, w, h); g.fillStyle = '#0b7a45'; g.fillRect(0, 0, w, 92); g.fillStyle = '#fff'; k.box(g, 18, 122, 170, 96, 18); g.fill(); g.fillStyle = '#c9efd4'; k.box(g, 66, 242, 172, 74, 18); g.fill(); g.fillStyle = '#fff'; k.box(g, 18, 340, 140, 70, 18); g.fill(); }), 0.4), k.chain(at, k.move(0, 0, 0.152)));
    const b = k.chain(k.move(0.72, 0.95, 0.72), k.turnY(-0.3), k.turnZ(0.05));
    s.add(k.solid(k.rectangle(1.05, 1.05, 0.5), 0.34, 0.12), k.LOOK.leaf, b);
    s.add(k.plate(0.74, 0.74, 0.35), k.printed(k.LOOK.leaf, tick), k.chain(b, k.move(0, 0, 0.172)));
  },
  spark: (s, k) => {
    const spark = (R) => { const c = []; for (let i = 0; i < 8; i++) { const a = Math.PI / 2 + i * Math.PI / 4, q = i % 2 ? R * 0.36 : R; c.push([Math.cos(a) * q, Math.sin(a) * q]); } return k.outline(c, [R * 0.1, R * 0.24], 6); };
    s.add(k.solid(spark(1.35), 0.26, 0.1, 0.24), k.LOOK.counter, k.chain(k.move(-0.25, 1.3, 0), k.turnY(0.42), k.turnZ(0.1)));
    s.add(k.solid(spark(0.62), 0.16, 0.06, 0.13), k.LOOK.gold, k.chain(k.move(1.05, 2.4, 0.3), k.turnY(-0.35), k.turnZ(-0.12)));
    s.add(k.solid(spark(0.42), 0.12, 0.05, 0.09), k.LOOK.gold, k.chain(k.move(1.05, 0.45, 0.5), k.turnY(-0.3)));
  },
  chart: (s, k) => {
    s.add(k.solid(k.rectangle(3.0, 0.24, 0.1), 1.5, 0.07), k.LOOK.counter, k.chain(k.turnY(-0.5), k.move(0, 0.12, 0)));
    [0.85, 1.35, 1.1, 2.25].forEach((h, i) => s.add(k.solid(k.rectangle(0.5, h, 0.12), 0.5, 0.09), i === 3 ? k.LOOK.rim : k.LOOK.paper, k.chain(k.turnY(-0.5), k.move(-1.02 + i * 0.68, 0.24 + h / 2, 0))));
    s.add(k.solid(k.starOutline(0.36, 0.185), 0.13, 0.05, 0.1), k.LOOK.gold, k.chain(k.turnY(-0.5), k.move(1.02, 2.95, 0), k.turnY(0.3)));
  },
  wallet: (s, k) => {
    const coin = k.disc(0.86, 0.26, 0.08), gold = Object.assign({}, k.LOOK.gold, { light: false });
    [[-0.55, 0, 0.1], [-0.5, 0.27, 0.06], [-0.6, 0.54, 0.12], [-0.53, 0.81, 0.07], [0.82, 0, 0.5], [0.76, 0.27, 0.52]].forEach((p) => s.add(coin, gold, k.move(p[0], p[1], p[2])));
    const face = k.sheet(512, 512, (g, w) => { g.fillStyle = '#ffb21a'; g.fillRect(0, 0, w, w); g.fillStyle = '#8a4b00'; g.textAlign = 'center'; k.font(g, k.DISPLAY, 380); g.fillText('\u20b9', w / 2, 388); });
    const at = k.chain(k.move(0.45, 1.75, 0.75), k.turnY(-0.35), k.turnZ(0.12));
    const round = []; for (let i = 0; i < 64; i++) { const a = i / 64 * Math.PI * 2; round.push([Math.cos(a) * 0.95, Math.sin(a) * 0.95]); }
    s.add(k.solid(round, 0.26, 0.09), gold, at);
    s.add(k.solid(round.map((p) => [p[0] * 0.74, p[1] * 0.74]), 0.02, 0.006), k.printed(k.LOOK.rim, face), k.chain(at, k.move(0, 0, 0.135)));
  },
  lock: (s, k) => {
    const shield = k.outline([[0, -1.45], [1.15, -0.5], [1.15, 0.95], [0, 1.3], [-1.15, 0.95], [-1.15, -0.5]], [0.3, 0.7, 0.2, 0.3, 0.2, 0.7], 8);
    const at = k.chain(k.move(0, 1.5, 0), k.turnY(0.42), k.turnX(-0.06));
    s.add(k.solid(shield, 0.42, 0.14), k.LOOK.counter, at);
    s.add(k.solid(shield.map((p) => [p[0] * 0.76, p[1] * 0.76]), 0.1, 0.035), k.LOOK.rim, k.chain(at, k.move(0, 0, 0.23)));
    s.add(k.solid(k.starOutline(0.56, 0.29), 0.16, 0.07, 0.12), k.LOOK.paper, k.chain(at, k.move(0, 0.05, 0.36)));
  },
};

(async () => {
  fs.mkdirSync(out, { recursive: true });
  const browser = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-webgl', '--ignore-gpu-blocklist'] });
  const page = await browser.newPage();
  page.on('pageerror', (e) => { throw e; });
  await page.goto(base + '/404.php');
  await page.setContent(`<style>
    @font-face{font-family:"Baloo Bhai 2";font-weight:700;src:url(${base}/assets/fonts/baloo-bhai-2-700.woff2)}
    @font-face{font-family:"Hind Vadodara";font-weight:600;src:url(${base}/assets/fonts/hind-vadodara-600.woff2)}</style>`);
  await page.addScriptTag({ url: base + '/assets/scene3d.js' });
  await page.evaluate(() => Promise.all([document.fonts.load('700 40px "Baloo Bhai 2"'), document.fonts.load('600 30px "Hind Vadodara"')]));

  const shoot = async (file, w, h, quality, options, build, yaw, pitch) => {
    const data = await page.evaluate(([w, h, quality, options, build, yaw, pitch]) => {
      const K = window.KrsScene;
      // Drawn at twice the size and scaled down: smooth edges.
      const c = document.createElement('canvas');
      c.style.cssText = `position:fixed;left:0;top:0;width:${w * 2}px;height:${h * 2}px`;
      document.body.appendChild(c);
      const s = new K.Stage(c, Object.assign({ keep: true, sharp: 1 }, options));
      if (build) new Function('return ' + build)()(s, K.kit); else K.scenes.counter(s).forEach((step) => step());
      s.resize(); s.draw(yaw, pitch, 0);
      const small = document.createElement('canvas'); small.width = w; small.height = h;
      const g = small.getContext('2d'); g.imageSmoothingQuality = 'high'; g.drawImage(c, 0, 0, w, h);
      c.remove();
      return small.toDataURL('image/webp', quality).split(',')[1];
    }, [w, h, quality, options, build ? build.toString() : '', yaw, pitch]);
    fs.writeFileSync(`${out}/${file}.webp`, Buffer.from(data, 'base64'));
    console.log(file, w + 'x' + h, fs.statSync(`${out}/${file}.webp`).size, 'bytes');
  };

  for (const [w, h, quality] of [[420, 450, 0.78], [760, 814, 0.72], [1120, 1200, 0.68]]) {
    await shoot('counter-' + w, w, h, quality, {}, null, 0, 0);
  }
  for (const name of Object.keys(objects)) {
    await shoot(name, 240, 240, 0.8, { eye: [0, 2.6, 8.4], at: [0, 1.4, 0], fov: 0.46 }, objects[name], 0, 0);
  }
  await browser.close();
})();
