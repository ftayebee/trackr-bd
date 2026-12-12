<script setup lang="ts">
/**
 * WebGL hero: browser hits (green) stream in from the left, converge in the first-party
 * server node (a lime glow), and leave as clean navy lanes to vendor destinations on the right.
 *
 * Drawn for the light landing page: normal alpha blending on a transparent canvas (additive
 * blending only brightens, so it would vanish on white), with saturated, darker colours.
 *
 * All particle motion is computed in the vertex shader from a single time uniform, so the
 * CPU does no per-particle work. Layout lives in normalised units and is scaled by uniforms,
 * which means a resize only updates a few uniforms and node positions.
 *
 * Emits `ready` after the first frame is drawn, and `unavailable` if WebGL cannot be used
 * (or the context is lost), so the parent can keep its static fallback visible.
 */
import type { ComponentPublicInstance } from 'vue'
import {
  BufferGeometry,
  Color,
  Float32BufferAttribute,
  Group,
  LineBasicMaterial,
  LineSegments,
  NormalBlending,
  PerspectiveCamera,
  Points,
  Scene,
  ShaderMaterial,
  Vector2,
  Vector3,
  WebGLRenderer,
} from 'three'
import { HERO_RECORD, SCENE_VENDORS } from '~/data/landing/hero'

const emit = defineEmits<{ ready: []; unavailable: [] }>()

const root = ref<HTMLDivElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)

interface SceneLabel {
  id: string
  kind: 'source' | 'server' | 'vendor'
  title: string
  detail?: string
}

const { t } = useI18n()
const VENDORS = SCENE_VENDORS.map(v => v ?? t('hero.scene.otherApi'))
const labels: SceneLabel[] = [
  { id: 'src', kind: 'source', title: t('hero.scene.browsers'), detail: t('hero.scene.firstPartyHits') },
  { id: 'srv', kind: 'server', title: HERO_RECORD.host, detail: t('hero.scene.container') },
  ...VENDORS.map((v, i) => ({ id: `v${i}`, kind: 'vendor' as const, title: v })),
]
const labelEls: (HTMLElement | null)[] = []
function setLabelEl(el: Element | ComponentPublicInstance | null, i: number) {
  labelEls[i] = el instanceof HTMLElement ? el : null
}

// sRGB colours from the logo palette; the custom shaders output them unconverted.
const GREEN = [0.353, 0.659, 0.059] as const // #5aa80f: inbound hits, a mid green that reads on white
const LIME = [0.655, 0.945, 0.004] as const // #a7f101: the logo lime, the server glow and the hand-over flash
const NAVY = [0.141, 0.251, 0.478] as const // #24407a: outbound lanes (--color-server)
const LEAF = 0x3d7a0c // --color-signal
const NAVY_HEX = 0x24407a

const CAM_DIST = 10
const FOV = 35
const SOURCE_COUNT = 14

const particleVertex = /* glsl */ `
uniform float uTime;
uniform vec2 uScale;
uniform float uPixelRatio;
uniform float uSize;
attribute vec3 aSrc;
attribute vec3 aDst;
attribute vec4 aRand; // x: phase, y: speed, z: jitter, w: size
varying vec3 vColor;
varying float vAlpha;

const vec3 GREEN = vec3(${GREEN.join(', ')});
const vec3 LIME = vec3(${LIME.join(', ')});
const vec3 NAVY = vec3(${NAVY.join(', ')});
const float IN_END = 0.54;
const float CORE_END = 0.62;

vec3 bez(vec3 a, vec3 b, vec3 c, vec3 d, float t) {
  float u = 1.0 - t;
  return u * u * u * a + 3.0 * u * u * t * b + 3.0 * u * t * t * c + t * t * t * d;
}

void main() {
  float cycle = fract(aRand.x + uTime * aRand.y);
  vec3 src = vec3(aSrc.x * uScale.x, aSrc.y * uScale.y, aSrc.z);
  vec3 dst = vec3(aDst.x * uScale.x, aDst.y * uScale.y, aDst.z);
  float reach = uScale.x * 0.5;
  vec3 pos;
  float lime;
  float flash = 0.0;

  if (cycle < IN_END) {
    // Inbound: noisy, wandering paths that tighten as they near the server.
    float t = cycle / IN_END;
    pos = bez(src, src + vec3(reach, 0.0, 0.0), vec3(-reach * 0.9, 0.0, 0.0), vec3(-0.12, 0.0, 0.0), t);
    float amp = aRand.z * (1.0 - t) * (1.0 - t);
    pos.y += sin(uTime * 1.3 + aRand.x * 40.0 + t * 9.0) * amp;
    pos.z += cos(uTime * 1.1 + aRand.x * 23.0 + t * 7.0) * amp;
    lime = 1.0;
  } else if (cycle < CORE_END) {
    // Inside the container: a short orbit where the colour turns over.
    float t = (cycle - IN_END) / (CORE_END - IN_END);
    float a = aRand.x * 6.2831 + t * 6.2831 * 1.25;
    float r = 0.12 + 0.2 * aRand.z;
    pos = vec3(cos(a) * r, sin(a) * r * 0.75, sin(a) * r * 0.6);
    lime = 1.0 - smoothstep(0.2, 0.8, t);
    flash = sin(t * 3.14159);
  } else {
    // Outbound: tight, ordered lanes.
    float t = (cycle - CORE_END) / (1.0 - CORE_END);
    pos = bez(vec3(0.12, 0.0, 0.0), vec3(reach * 0.9, 0.0, 0.0), dst - vec3(reach, 0.0, 0.0), dst, t);
    pos.y += (aRand.z - 0.2) * 0.05 * sin(t * 3.14159);
    lime = 0.0;
  }

  vColor = mix(mix(NAVY, GREEN, lime), LIME, flash * 0.7);
  vAlpha = smoothstep(0.0, 0.06, cycle) * (1.0 - smoothstep(0.93, 1.0, cycle)) * mix(0.95, 0.7, lime);

  vec4 mv = modelViewMatrix * vec4(pos, 1.0);
  gl_Position = projectionMatrix * mv;
  gl_PointSize = uSize * aRand.w * uPixelRatio * (1.0 + flash * 0.8) * (${CAM_DIST.toFixed(1)} / -mv.z);
}
`

const particleFragment = /* glsl */ `
varying vec3 vColor;
varying float vAlpha;
void main() {
  float d = length(gl_PointCoord - 0.5);
  if (d > 0.5) discard;
  // A crisp disc with a soft rim: soft-edged sprites look washed out on a light page.
  float a = 1.0 - smoothstep(0.28, 0.5, d);
  gl_FragColor = vec4(vColor, a * vAlpha);
}
`

const glowVertex = /* glsl */ `
uniform float uTime;
uniform float uPixelRatio;
attribute float aSize;
attribute vec3 aColor;
attribute float aPulse;
attribute float aWhite;
varying vec3 vColor;
varying float vWhite;
void main() {
  vColor = aColor;
  vWhite = aWhite;
  vec4 mv = modelViewMatrix * vec4(position, 1.0);
  gl_Position = projectionMatrix * mv;
  float pulse = 1.0 + aPulse * 0.08 * sin(uTime * 1.6 + position.y * 3.0);
  gl_PointSize = aSize * pulse * uPixelRatio * (${CAM_DIST.toFixed(1)} / -mv.z);
}
`

const glowFragment = /* glsl */ `
varying vec3 vColor;
varying float vWhite;
void main() {
  float d = length(gl_PointCoord - 0.5) * 2.0;
  if (d > 1.0) discard;
  // Soft tinted halo and a solid core; the server core is white (lit), the other nodes solid colour.
  float halo = pow(1.0 - d, 1.7) * 0.5;
  float core = 1.0 - smoothstep(0.16, 0.24, d);
  vec3 col = mix(vColor, vec3(1.0), core * vWhite);
  gl_FragColor = vec4(col, max(halo, core * 0.95));
}
`

let cleanup: (() => void) | null = null

onMounted(() => {
  const el = root.value
  const cv = canvas.value
  if (!el || !cv) return

  // three r150+ needs WebGL2. Probe on a throwaway canvas so the real one keeps its attributes.
  const probe = document.createElement('canvas')
  if (!probe.getContext('webgl2')) {
    emit('unavailable')
    return
  }

  let renderer: WebGLRenderer
  try {
    // Transparent canvas: the page's light backdrop shows through (see .hero-scene in HeroScene.vue).
    renderer = new WebGLRenderer({ canvas: cv, antialias: true, alpha: true, powerPreference: 'default' })
  } catch {
    emit('unavailable')
    return
  }

  const reducedQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
  let reduced = reducedQuery.matches

  const pixelRatio = Math.min(window.devicePixelRatio || 1, 2)
  renderer.setPixelRatio(pixelRatio)
  renderer.setClearColor(0xffffff, 0)

  const scene = new Scene()
  const camera = new PerspectiveCamera(FOV, 1, 0.1, 100)
  camera.position.set(0, 0, CAM_DIST)

  // Deterministic pseudo-random so every load looks the same composition.
  let seed = 7
  const rand = () => {
    seed = (seed * 16807) % 2147483647
    return (seed - 1) / 2147483646
  }

  // Normalised layout: sources at x = -1, server at origin, vendors at x = +1.
  const sources = Array.from({ length: SOURCE_COUNT }, (_, i) => {
    const y = -1 + (2 * i) / (SOURCE_COUNT - 1) + (rand() - 0.5) * 0.08
    return new Vector3(-1 - rand() * 0.06, y, (rand() - 0.5) * 2.4)
  })
  const vendors = VENDORS.map((_, i) => new Vector3(1, (0.85 - (1.7 * i) / (VENDORS.length - 1)), (rand() - 0.5) * 0.8))

  // --- Particles --------------------------------------------------------------------------
  const count = el.clientWidth < 640 ? 1300 : 2600
  const aSrc = new Float32Array(count * 3)
  const aDst = new Float32Array(count * 3)
  const aRand = new Float32Array(count * 4)
  for (let i = 0; i < count; i++) {
    const s = sources[Math.floor(rand() * SOURCE_COUNT)]!
    const d = vendors[Math.floor(rand() * vendors.length)]!
    aSrc.set([s.x, s.y, s.z], i * 3)
    aDst.set([d.x, d.y, d.z], i * 3)
    aRand.set([rand(), 0.07 + rand() * 0.06, 0.05 + rand() * 0.3, 0.6 + rand() * 0.9], i * 4)
  }
  const particleGeo = new BufferGeometry()
  // `position` is unused by the shader but three needs it for draw-range/bounds bookkeeping.
  particleGeo.setAttribute('position', new Float32BufferAttribute(new Float32Array(count * 3), 3))
  particleGeo.setAttribute('aSrc', new Float32BufferAttribute(aSrc, 3))
  particleGeo.setAttribute('aDst', new Float32BufferAttribute(aDst, 3))
  particleGeo.setAttribute('aRand', new Float32BufferAttribute(aRand, 4))
  const particleMat = new ShaderMaterial({
    vertexShader: particleVertex,
    fragmentShader: particleFragment,
    uniforms: {
      uTime: { value: 0 },
      uScale: { value: new Vector2(1, 1) },
      uPixelRatio: { value: pixelRatio },
      uSize: { value: 4.2 },
    },
    transparent: true,
    depthWrite: false,
    blending: NormalBlending,
  })
  const particles = new Points(particleGeo, particleMat)
  particles.frustumCulled = false // positions come from the shader, so bounds are meaningless
  scene.add(particles)

  // --- Node glows (server, vendors, sources) in one draw call ------------------------------
  const glowCount = 1 + VENDORS.length + SOURCE_COUNT
  const glowPos = new Float32Array(glowCount * 3)
  const glowSize = new Float32Array(glowCount)
  const glowColor = new Float32Array(glowCount * 3)
  const glowPulse = new Float32Array(glowCount)
  const glowWhite = new Float32Array(glowCount)
  glowSize[0] = 150
  glowColor.set(LIME, 0)
  glowPulse[0] = 1
  glowWhite[0] = 1
  for (let i = 0; i < VENDORS.length; i++) {
    glowSize[1 + i] = 30
    glowColor.set(NAVY, (1 + i) * 3)
    glowPulse[1 + i] = 0.6
  }
  for (let i = 0; i < SOURCE_COUNT; i++) {
    const k = 1 + VENDORS.length + i
    glowSize[k] = 12
    glowColor.set(GREEN, k * 3)
  }
  const glowGeo = new BufferGeometry()
  glowGeo.setAttribute('position', new Float32BufferAttribute(glowPos, 3))
  glowGeo.setAttribute('aSize', new Float32BufferAttribute(glowSize, 1))
  glowGeo.setAttribute('aColor', new Float32BufferAttribute(glowColor, 3))
  glowGeo.setAttribute('aPulse', new Float32BufferAttribute(glowPulse, 1))
  glowGeo.setAttribute('aWhite', new Float32BufferAttribute(glowWhite, 1))
  const glowMat = new ShaderMaterial({
    vertexShader: glowVertex,
    fragmentShader: glowFragment,
    uniforms: { uTime: { value: 0 }, uPixelRatio: { value: pixelRatio } },
    transparent: true,
    depthWrite: false,
    blending: NormalBlending,
  })
  const glows = new Points(glowGeo, glowMat)
  glows.frustumCulled = false
  scene.add(glows)

  // --- Wire frames: browser windows (green) and vendor squares (navy) -----------------------
  const FRAME_VERTS_PER_SOURCE = 10 // 4 edges + title bar = 5 segments
  const FRAME_VERTS_PER_VENDOR = 8
  const frameVertCount = SOURCE_COUNT * FRAME_VERTS_PER_SOURCE + VENDORS.length * FRAME_VERTS_PER_VENDOR
  const framePos = new Float32Array(frameVertCount * 3)
  const frameColor = new Float32Array(frameVertCount * 3)
  const leafLinear = new Color(LEAF)
  const navyLinear = new Color(NAVY_HEX)
  for (let v = 0; v < frameVertCount; v++) {
    const c = v < SOURCE_COUNT * FRAME_VERTS_PER_SOURCE ? leafLinear : navyLinear
    frameColor.set([c.r, c.g, c.b], v * 3)
  }
  const frameGeo = new BufferGeometry()
  const framePosAttr = new Float32BufferAttribute(framePos, 3)
  frameGeo.setAttribute('position', framePosAttr)
  frameGeo.setAttribute('color', new Float32BufferAttribute(frameColor, 3))
  const frameMat = new LineBasicMaterial({ vertexColors: true, transparent: true, opacity: 0.75, blending: NormalBlending, depthWrite: false })
  const frames = new LineSegments(frameGeo, frameMat)
  frames.frustumCulled = false
  scene.add(frames)

  // --- Server rings ------------------------------------------------------------------------
  function dashedRing(radius: number, dashes: number, fill: number) {
    const pts: number[] = []
    const steps = 4
    for (let d = 0; d < dashes; d++) {
      const a0 = (d / dashes) * Math.PI * 2
      const span = (fill / dashes) * Math.PI * 2
      for (let s = 0; s < steps; s++) {
        const a = a0 + (span * s) / steps
        const b = a0 + (span * (s + 1)) / steps
        pts.push(Math.cos(a) * radius, Math.sin(a) * radius, 0, Math.cos(b) * radius, Math.sin(b) * radius, 0)
      }
    }
    const g = new BufferGeometry()
    g.setAttribute('position', new Float32BufferAttribute(pts, 3))
    return g
  }
  const ringGroup = new Group()
  const ringGeoA = dashedRing(0.62, 36, 0.55)
  const ringGeoB = dashedRing(0.9, 6, 0.7)
  const ringMatA = new LineBasicMaterial({ color: NAVY_HEX, transparent: true, opacity: 0.5, blending: NormalBlending, depthWrite: false })
  const ringMatB = new LineBasicMaterial({ color: LEAF, transparent: true, opacity: 0.4, blending: NormalBlending, depthWrite: false })
  const ringA = new LineSegments(ringGeoA, ringMatA)
  const ringB = new LineSegments(ringGeoB, ringMatB)
  ringB.rotation.x = 1.15
  ringGroup.add(ringA, ringB)
  scene.add(ringGroup)

  // --- Layout ------------------------------------------------------------------------------
  const world = { sx: 1, sy: 1 }
  const labelWorld: Vector3[] = labels.map(() => new Vector3())
  let width = 1
  let height = 1

  function layout() {
    const halfH = Math.tan((FOV * Math.PI) / 360) * CAM_DIST
    const aspect = width / height
    const halfW = halfH * aspect
    // From 768px (same breakpoint as the label CSS) vendor labels sit to the right of their
    // node, so keep ~140 CSS px of room there. Below it they sit above-left of the node.
    const wide = width >= 768
    const labelRoom = wide ? 140 * (halfW / (width / 2)) : 0
    world.sx = Math.min(halfW * 0.8, halfW - labelRoom, halfH * 2.8)
    world.sy = halfH * (aspect < 1.2 ? 0.5 : 0.54)
    const scale: Vector2 = particleMat.uniforms.uScale!.value
    scale.set(world.sx, world.sy)

    const { sx, sy } = world
    glowSize[0] = 150 * Math.min(1, Math.max(0.6, width / 1100))
    glowGeo.attributes.aSize!.needsUpdate = true
    glowPos.set([0, 0, 0], 0)
    vendors.forEach((v, i) => glowPos.set([v.x * sx, v.y * sy, v.z], (1 + i) * 3))
    sources.forEach((s, i) => glowPos.set([s.x * sx + 0.02, s.y * sy - 0.02, s.z], (1 + VENDORS.length + i) * 3))
    glowGeo.attributes.position!.needsUpdate = true

    // Browser windows: small rectangles with a title bar, centred on each source.
    const w = Math.min(0.34, sx * 0.07)
    const h = w * 0.68
    let o = 0
    const seg = (x1: number, y1: number, x2: number, y2: number, z: number) => {
      framePos.set([x1, y1, z, x2, y2, z], o)
      o += 6
    }
    for (const s of sources) {
      const cx = s.x * sx
      const cy = s.y * sy
      const l = cx - w / 2
      const r = cx + w / 2
      const t = cy + h / 2
      const b = cy - h / 2
      seg(l, t, r, t, s.z)
      seg(r, t, r, b, s.z)
      seg(r, b, l, b, s.z)
      seg(l, b, l, t, s.z)
      seg(l, t - h * 0.28, r, t - h * 0.28, s.z)
    }
    const q = 0.11
    for (const v of vendors) {
      const cx = v.x * sx
      const cy = v.y * sy
      seg(cx - q, cy + q, cx + q, cy + q, v.z)
      seg(cx + q, cy + q, cx + q, cy - q, v.z)
      seg(cx + q, cy - q, cx - q, cy - q, v.z)
      seg(cx - q, cy - q, cx - q, cy + q, v.z)
    }
    framePosAttr.needsUpdate = true

    labelWorld[0]!.set(-sx, -sy - h - 0.42, 0)
    labelWorld[1]!.set(0, -1.15, 0)
    vendors.forEach((v, i) => labelWorld[2 + i]!.set(v.x * sx, v.y * sy, v.z))
  }

  const projected = new Vector3()
  function placeLabels() {
    for (let i = 0; i < labels.length; i++) {
      const node = labelEls[i]
      if (!node) continue
      projected.copy(labelWorld[i]!).project(camera)
      const x = (projected.x * 0.5 + 0.5) * width
      const y = (-projected.y * 0.5 + 0.5) * height
      node.style.transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0)`
    }
  }

  // --- Motion ------------------------------------------------------------------------------
  const pointer = { x: 0, y: 0 }
  const cam = { x: 0, y: 0 }
  let time = reduced ? 14 : 0
  let raf = 0
  let last = 0
  let visible = true
  let lost = false
  let announced = false

  function update(dt: number) {
    time += dt
    particleMat.uniforms.uTime!.value = time
    glowMat.uniforms.uTime!.value = time
    ringA.rotation.z = -time * 0.12
    ringB.rotation.z = time * 0.2
    ringGroup.rotation.y = Math.sin(time * 0.2) * 0.15

    const idleX = Math.sin(time * 0.13) * 0.35
    const idleY = Math.cos(time * 0.11) * 0.18
    const k = 1 - Math.pow(0.0025, dt) // frame-rate independent easing
    cam.x += (pointer.x * 1.1 + idleX - cam.x) * k
    cam.y += (pointer.y * 0.55 + idleY - cam.y) * k
    camera.position.set(cam.x, cam.y, CAM_DIST)
    camera.lookAt(0, 0, 0)
  }

  function draw() {
    renderer.render(scene, camera)
    placeLabels()
    if (!announced) {
      announced = true
      emit('ready')
    }
  }

  function frame(now: number) {
    raf = requestAnimationFrame(frame)
    const dt = Math.min((now - last) / 1000, 1 / 20)
    last = now
    update(dt)
    draw()
  }

  function syncLoop() {
    const shouldRun = visible && !document.hidden && !reduced && !lost
    if (shouldRun && !raf) {
      last = performance.now()
      raf = requestAnimationFrame(frame)
    } else if (!shouldRun && raf) {
      cancelAnimationFrame(raf)
      raf = 0
    }
  }

  function renderStill() {
    // Static composition for reduced motion: particles are spread along their paths by phase.
    particleMat.uniforms.uTime!.value = time
    glowMat.uniforms.uTime!.value = time
    camera.position.set(0, 0, CAM_DIST)
    camera.lookAt(0, 0, 0)
    draw()
  }

  function resize() {
    const r = el!.getBoundingClientRect()
    width = Math.max(1, Math.round(r.width))
    height = Math.max(1, Math.round(r.height))
    renderer.setSize(width, height, false)
    camera.aspect = width / height
    camera.updateProjectionMatrix()
    layout()
    if (!raf && !lost) renderStill()
  }

  // --- Observers and listeners ----------------------------------------------------------------
  const ro = new ResizeObserver(resize)
  ro.observe(el)

  const io = new IntersectionObserver((entries) => {
    visible = entries.some(e => e.isIntersecting)
    syncLoop()
  })
  io.observe(el)

  const onVisibility = () => syncLoop()
  document.addEventListener('visibilitychange', onVisibility)

  const onPointer = (e: PointerEvent) => {
    if (reduced || e.pointerType === 'touch') return
    const r = el.getBoundingClientRect()
    pointer.x = Math.max(-1, Math.min(1, ((e.clientX - r.left) / r.width) * 2 - 1))
    pointer.y = Math.max(-1, Math.min(1, -(((e.clientY - r.top) / r.height) * 2 - 1)))
  }
  window.addEventListener('pointermove', onPointer, { passive: true })

  const onReducedChange = (e: MediaQueryListEvent) => {
    reduced = e.matches
    if (reduced) {
      pointer.x = 0
      pointer.y = 0
    }
    syncLoop()
    if (reduced && !lost) renderStill()
  }
  reducedQuery.addEventListener('change', onReducedChange)

  const onContextLost = (e: Event) => {
    e.preventDefault()
    lost = true
    syncLoop()
    emit('unavailable')
  }
  cv.addEventListener('webglcontextlost', onContextLost)

  resize()
  syncLoop()

  cleanup = () => {
    if (raf) cancelAnimationFrame(raf)
    raf = 0
    ro.disconnect()
    io.disconnect()
    document.removeEventListener('visibilitychange', onVisibility)
    window.removeEventListener('pointermove', onPointer)
    reducedQuery.removeEventListener('change', onReducedChange)
    cv.removeEventListener('webglcontextlost', onContextLost)
    for (const g of [particleGeo, glowGeo, frameGeo, ringGeoA, ringGeoB]) g.dispose()
    for (const m of [particleMat, glowMat, frameMat, ringMatA, ringMatB]) m.dispose()
    scene.clear()
    renderer.dispose()
    renderer.forceContextLoss()
  }
})

onBeforeUnmount(() => {
  cleanup?.()
  cleanup = null
})
</script>

<template>
  <!-- Fills its positioned parent. The canvas is taken out of flow too: as an in-flow child its
       own pixel height fed back into the measured box, so the canvas outgrew the band and the
       scene's centre slid down behind the DNS strip on wide windows. -->
  <div ref="root" class="absolute inset-0 overflow-hidden">
    <canvas ref="canvas" class="absolute inset-0 block size-full" aria-hidden="true" />
    <div class="pointer-events-none absolute inset-0 select-none" aria-hidden="true">
      <div
        v-for="(label, i) in labels"
        :key="label.id"
        :ref="(node) => setLabelEl(node, i)"
        class="absolute left-0 top-0 will-change-transform"
      >
        <div
          class="scene-label"
          :class="`scene-label--${label.kind}`"
        >
          <span class="font-mono" :class="label.kind === 'source' ? 'text-signal' : 'text-fg'">{{ label.title }}</span>
          <span v-if="label.detail" class="mt-0.5 block font-mono text-[10px] text-muted">{{ label.detail }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.scene-label {
  white-space: nowrap;
  font-size: 11px;
  line-height: 1.25;
  letter-spacing: 0.02em;
  /* A halo in the page colour keeps labels legible where particles pass behind them. */
  text-shadow: 0 0 6px var(--color-ink), 0 0 2px var(--color-ink), 0 0 1px var(--color-ink);
}
.scene-label--server {
  transform: translate(-50%, 0);
  text-align: center;
}
/* The source node sits near the left edge: centring its label there clips it on phones. */
.scene-label--source {
  transform: translate(-12px, 0);
  text-align: left;
}
/* Narrow screens: vendor labels sit above-left of their node so they never leave the canvas. */
.scene-label--vendor {
  transform: translate(calc(-100% + 6px), calc(-100% - 8px));
  text-align: right;
  font-size: 10px;
}
@media (min-width: 768px) {
  .scene-label { font-size: 12px; }
  .scene-label--source {
    transform: translate(-50%, 0);
    text-align: center;
  }
  .scene-label--vendor {
    transform: translate(16px, -50%);
    text-align: left;
    font-size: 12px;
  }
}
</style>
