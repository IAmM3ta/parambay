import React, { useEffect, useRef, useState } from "react";
import * as THREE from "three";
import { OrbitControls } from "three/examples/jsm/controls/OrbitControls.js";
import { RoomEnvironment } from "three/examples/jsm/environments/RoomEnvironment.js";
import type {
  CameraPreset,
  EngineeringEstimate,
  ParamBayTheme,
  StructureConfig,
} from "../types/parambay";
import { getFinishMeta, getGlazingMeta, getLoadZoneMeta } from "../lib/catalog";
import { formatCompactCurrency, formatCurrency } from "../lib/estimator";
import {
  FT_TO_METERS,
  type StudioMaterialPalette,
} from "../modules/BaseProductModule";
import { productRegistry } from "../modules/ProductRegistry";

interface ArchitecturalViewportProps {
  config: StructureConfig;
  estimate: EngineeringEstimate;
  theme?: ParamBayTheme;
  /** When true the viewport stays mounted but its animation loop is paused (e.g. About tab). */
  paused?: boolean;
}

interface StageTheme {
  background: number;
  fogNear: number;
  fogFar: number;
  exposure: number;
  environmentIntensity: number;
  hemiSky: number;
  hemiGround: number;
  hemiIntensity: number;
  keyColor: number;
  keyIntensity: number;
  fillColor: number;
  fillIntensity: number;
  rimColor: number;
  rimIntensity: number;
  floor: number;
  plinth: number;
  wall: number;
  trim: number;
  trimMetalness: number;
  trimRoughness: number;
  reveal: number;
  revealMetalness: number;
  revealRoughness: number;
  grid: number;
  gridOpacity: number;
  glassTransmissionScale: number;
  glassEnvIntensity: number;
}

/** Daylight showroom (opt-in via data-theme="light"). */
const LIGHT_STAGE: StageTheme = {
  background: 0xeae7e0,
  fogNear: 26,
  fogFar: 68,
  exposure: 1.06,
  environmentIntensity: 0.88,
  hemiSky: 0xf5f8fc,
  hemiGround: 0xd8d1c5,
  hemiIntensity: 0.95,
  keyColor: 0xfffdf8,
  keyIntensity: 2.05,
  fillColor: 0xe8eef6,
  fillIntensity: 0,
  rimColor: 0xffebd4,
  rimIntensity: 0.55,
  floor: 0xeae7e0,
  plinth: 0xf1ece2,
  wall: 0xd9d2c5,
  trim: 0xcbc3b5,
  trimMetalness: 0.05,
  trimRoughness: 0.78,
  reveal: 0x26292d,
  revealMetalness: 0.25,
  revealRoughness: 0.55,
  grid: 0xc2b9aa,
  gridOpacity: 0.34,
  glassTransmissionScale: 1,
  glassEnvIntensity: 1.35,
};

/** Night-gallery architectural stage (default). */
const DARK_STAGE: StageTheme = {
  background: 0x10141b,
  fogNear: 34,
  fogFar: 90,
  exposure: 1.0,
  environmentIntensity: 0.8,
  hemiSky: 0x8fa4c0,
  hemiGround: 0x141920,
  hemiIntensity: 0.38,
  keyColor: 0xfff4e6,
  keyIntensity: 1.7,
  fillColor: 0xbcd2f0,
  fillIntensity: 0.45,
  rimColor: 0xffc98a,
  rimIntensity: 1.1,
  floor: 0x0e1218,
  plinth: 0x12171f,
  wall: 0x1d232d,
  trim: 0x6b5436,
  trimMetalness: 0.62,
  trimRoughness: 0.42,
  reveal: 0x4a3a2a,
  revealMetalness: 0.78,
  revealRoughness: 0.3,
  grid: 0x2c3646,
  gridOpacity: 0.85,
  glassTransmissionScale: 1,
  glassEnvIntensity: 1.1,
};

function stageFor(theme: ParamBayTheme): StageTheme {
  return theme === "light" ? LIGHT_STAGE : DARK_STAGE;
}

function disposeMaterial(mat: THREE.Material) {
  const record = mat as unknown as Record<string, unknown>;
  for (const key of [
    "map",
    "normalMap",
    "roughnessMap",
    "metalnessMap",
    "aoMap",
    "emissiveMap",
    "alphaMap",
    "envMap",
  ]) {
    const tex = record[key];
    if (tex instanceof THREE.Texture) {
      tex.dispose();
    }
  }
  mat.dispose();
}

function disposeGroup(group: THREE.Group) {
  const seenMaterials = new Set<THREE.Material>();
  group.traverse((obj) => {
    if (obj instanceof THREE.Mesh || obj instanceof THREE.LineSegments) {
      obj.geometry?.dispose();
      const mat = obj.material;
      if (Array.isArray(mat)) {
        mat.forEach((m) => seenMaterials.add(m));
      } else if (mat) {
        seenMaterials.add(mat);
      }
    } else if (obj instanceof THREE.Light) {
      if ("shadow" in obj && obj.shadow && obj.shadow.map) {
        obj.shadow.map.dispose();
      }
      obj.dispose();
    }
  });
  seenMaterials.forEach(disposeMaterial);
  group.clear();
}

function createMaterialPalette(
  config: StructureConfig,
  stage: StageTheme
): StudioMaterialPalette {
  const finishMeta = getFinishMeta(config.finish);
  const glazingMeta = getGlazingMeta(config.glazing);

  return {
    frameMat: new THREE.MeshStandardMaterial({
      color: new THREE.Color(finishMeta.swatchHex),
      metalness: finishMeta.metalness,
      roughness: finishMeta.roughness,
      envMapIntensity: 1.15,
    }),
    stainlessMat: new THREE.MeshStandardMaterial({
      color: 0xd8dde2,
      metalness: 0.94,
      roughness: 0.18,
      envMapIntensity: 1.3,
    }),
    travertineMat: new THREE.MeshStandardMaterial({
      color: stage.plinth,
      roughness: 0.78,
      metalness: 0.06,
    }),
    wallMat: new THREE.MeshStandardMaterial({
      color: stage.wall,
      roughness: 0.88,
      metalness: 0.03,
    }),
    trimMat: new THREE.MeshStandardMaterial({
      color: stage.trim,
      roughness: stage.trimRoughness,
      metalness: stage.trimMetalness,
    }),
    darkRevealMat: new THREE.MeshStandardMaterial({
      color: stage.reveal,
      roughness: stage.revealRoughness,
      metalness: stage.revealMetalness,
    }),
    glassMat: new THREE.MeshPhysicalMaterial({
      color: new THREE.Color(glazingMeta.swatchHex),
      transmission:
        glazingMeta.transmission * stage.glassTransmissionScale,
      transparent: true,
      opacity: 1,
      roughness: glazingMeta.roughness,
      metalness: 0.05,
      ior: 1.52,
      reflectivity: 0.94,
      clearcoat: 1.0,
      clearcoatRoughness: 0.04,
      thickness: 0.18,
      envMapIntensity: stage.glassEnvIntensity,
      side: THREE.DoubleSide,
    }),
    spandrelMat: new THREE.MeshPhysicalMaterial({
      color:
        config.glazing === "solar-bronze"
          ? 0x3b2f24
          : config.glazing === "frosted"
            ? 0x5c6669
            : 0x212c34,
      metalness: 0.42,
      roughness: 0.09,
      clearcoat: 1.0,
      clearcoatRoughness: 0.05,
      envMapIntensity: 1.5,
    }),
    gridLineColor: stage.grid,
    gridLineOpacity: stage.gridOpacity,
  };
}

export const ArchitecturalViewport: React.FC<ArchitecturalViewportProps> = ({
  config,
  estimate,
  theme = "dark",
  paused = false,
}) => {
  const pausedRef = useRef(paused);
  const resumeLoopRef = useRef<(() => void) | null>(null);
  const containerRef = useRef<HTMLDivElement | null>(null);
  const [cameraPreset, setCameraPreset] =
    useState<CameraPreset>("three-quarter");
  const [webglFailed, setWebglFailed] = useState(false);

  const sceneRef = useRef<{
    scene: THREE.Scene;
    camera: THREE.PerspectiveCamera;
    renderer: THREE.WebGLRenderer;
    controls: OrbitControls;
    structureGroup: THREE.Group;
    animTargetPos: THREE.Vector3 | null;
    animTargetLook: THREE.Vector3 | null;
  } | null>(null);

  const computeCameraVectors = (
    preset: CameraPreset,
    cfg: StructureConfig,
    aspect = 1.25
  ): { pos: THREE.Vector3; look: THREE.Vector3 } => {
    const W = cfg.widthFt * FT_TO_METERS;
    const D = cfg.depthFt * FT_TO_METERS;
    const H = cfg.heightFt * FT_TO_METERS;
    const narrowBoost = aspect < 1.05 ? 1.22 : 1.0;
    const radius = Math.max(W * 0.82, D * 1.2, H * 1.18, 4.6) * narrowBoost;
    const lookY = cfg.structure === "canopy" ? H * 0.58 : H * 0.48;
    const look = new THREE.Vector3(0, lookY, 0);

    if (preset === "front") {
      return {
        pos: new THREE.Vector3(0, lookY + radius * 0.2, radius * 2.45),
        look,
      };
    }
    if (preset === "top") {
      return {
        pos: new THREE.Vector3(0.01, radius * 2.55, radius * 0.75),
        look: new THREE.Vector3(0, lookY * 0.35, 0),
      };
    }
    return {
      pos: new THREE.Vector3(
        radius * 1.62,
        lookY + radius * 0.84,
        radius * 1.88
      ),
      look,
    };
  };

  useEffect(() => {
    const container = containerRef.current;
    if (!container) return;

    let renderer: THREE.WebGLRenderer;
    try {
      renderer = new THREE.WebGLRenderer({
        antialias: true,
        alpha: false,
        powerPreference: "high-performance",
      });
      if (!renderer.getContext()) {
        throw new Error("WebGL context unavailable");
      }
    } catch {
      setWebglFailed(true);
      return;
    }

    setWebglFailed(false);

    const scene = new THREE.Scene();
    const stage = stageFor(theme);
    scene.background = new THREE.Color(stage.background);
    scene.fog = new THREE.Fog(stage.background, stage.fogNear, stage.fogFar);

    const width = container.clientWidth || 800;
    const height = container.clientHeight || 500;

    const camera = new THREE.PerspectiveCamera(36, width / height, 0.1, 140);
    renderer.setSize(width, height);
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = stage.exposure;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;

    // Expose read-only memory telemetry on canvas for automated leak verification.
    (
      renderer.domElement as HTMLCanvasElement & {
        __parambayGetMemory?: () => {
          geometries: number;
          textures: number;
          programs: number;
        };
      }
    ).__parambayGetMemory = () => ({
      geometries: renderer.info.memory.geometries,
      textures: renderer.info.memory.textures,
      programs: renderer.info.programs?.length ?? 0,
    });

    container.appendChild(renderer.domElement);

    const pmremGenerator = new THREE.PMREMGenerator(renderer);
    pmremGenerator.compileEquirectangularShader();
    const roomEnv = new RoomEnvironment();
    const envRT = pmremGenerator.fromScene(roomEnv, 0.04);
    scene.environment = envRT.texture;
    scene.environmentIntensity = stage.environmentIntensity;
    roomEnv.dispose();
    pmremGenerator.dispose();

    const hemiLight = new THREE.HemisphereLight(
      stage.hemiSky,
      stage.hemiGround,
      stage.hemiIntensity
    );
    scene.add(hemiLight);

    const keyLight = new THREE.DirectionalLight(
      stage.keyColor,
      stage.keyIntensity
    );
    keyLight.position.set(11, 16, 13);
    keyLight.castShadow = true;
    keyLight.shadow.mapSize.width = 2048;
    keyLight.shadow.mapSize.height = 2048;
    keyLight.shadow.camera.near = 2;
    keyLight.shadow.camera.far = 48;
    keyLight.shadow.camera.left = -14;
    keyLight.shadow.camera.right = 14;
    keyLight.shadow.camera.top = 14;
    keyLight.shadow.camera.bottom = -14;
    keyLight.shadow.bias = -0.0004;
    keyLight.shadow.normalBias = 0.025;
    scene.add(keyLight);

    const rimLight = new THREE.DirectionalLight(
      stage.rimColor,
      stage.rimIntensity
    );
    rimLight.position.set(-10, 9, -8);
    scene.add(rimLight);

    // Cool fill from the camera-left side lifts shadowed metal faces on the dark stage.
    const fillLight = new THREE.DirectionalLight(
      stage.fillColor,
      stage.fillIntensity
    );
    fillLight.position.set(-12, 7, 12);
    scene.add(fillLight);

    const floorGeo = new THREE.PlaneGeometry(140, 140);
    const floorMat = new THREE.MeshStandardMaterial({
      color: stage.floor,
      roughness: 0.96,
      metalness: 0.0,
    });
    const floor = new THREE.Mesh(floorGeo, floorMat);
    floor.rotation.x = -Math.PI / 2;
    floor.position.y = -0.181;
    floor.receiveShadow = true;
    scene.add(floor);

    const structureGroup = new THREE.Group();
    scene.add(structureGroup);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.06;
    controls.enablePan = false;
    controls.minDistance = 4.0;
    controls.maxDistance = 48;
    controls.maxPolarAngle = Math.PI / 2 - 0.04;

    const initial = computeCameraVectors("three-quarter", config, width / height);
    camera.position.copy(initial.pos);
    controls.target.copy(initial.look);
    controls.update();

    const state = {
      scene,
      camera,
      renderer,
      controls,
      structureGroup,
      animTargetPos: null as THREE.Vector3 | null,
      animTargetLook: null as THREE.Vector3 | null,
    };
    sceneRef.current = state;

    const onControlStart = () => {
      state.animTargetPos = null;
      state.animTargetLook = null;
    };
    controls.addEventListener("start", onControlStart);

    const resizeObserver = new ResizeObserver((entries) => {
      for (const entry of entries) {
        const w = Math.max(1, entry.contentRect.width);
        const h = Math.max(1, entry.contentRect.height);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
      }
    });
    resizeObserver.observe(container);

    let rafId = 0;
    const animate = () => {
      if (pausedRef.current) {
        rafId = 0;
        return;
      }
      rafId = requestAnimationFrame(animate);
      if (state.animTargetPos && state.animTargetLook) {
        camera.position.lerp(state.animTargetPos, 0.12);
        controls.target.lerp(state.animTargetLook, 0.12);
        if (
          camera.position.distanceTo(state.animTargetPos) < 0.03 &&
          controls.target.distanceTo(state.animTargetLook) < 0.03
        ) {
          camera.position.copy(state.animTargetPos);
          controls.target.copy(state.animTargetLook);
          state.animTargetPos = null;
          state.animTargetLook = null;
        }
      }
      controls.update();
      renderer.render(scene, camera);
    };
    resumeLoopRef.current = () => {
      if (rafId === 0 && !pausedRef.current) {
        animate();
      }
    };
    animate();

    return () => {
      resumeLoopRef.current = null;
      cancelAnimationFrame(rafId);
      resizeObserver.disconnect();
      controls.removeEventListener("start", onControlStart);
      controls.dispose();

      disposeGroup(structureGroup);
      floorGeo.dispose();
      floorMat.dispose();
      if (keyLight.shadow.map) {
        keyLight.shadow.map.dispose();
      }
      envRT.dispose();
      scene.environment = null;
      scene.clear();

      renderer.renderLists.dispose();
      renderer.dispose();
      renderer.forceContextLoss();

      if (renderer.domElement.parentNode === container) {
        container.removeChild(renderer.domElement);
      }
      sceneRef.current = null;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [theme]);

  useEffect(() => {
    pausedRef.current = paused;
    if (!paused) {
      resumeLoopRef.current?.();
      // The host may have been display:none while hidden; force a resize pass.
      window.dispatchEvent(new Event("resize"));
    }
  }, [paused]);

  // Delegate procedural geometry build cleanly to the registered ProductModule
  useEffect(() => {
    const ctx = sceneRef.current;
    if (!ctx) return;
    disposeGroup(ctx.structureGroup);
    const activeModule = productRegistry.get(config.structure);
    const palette = createMaterialPalette(config, stageFor(theme));
    const built = activeModule.buildGeometry(config, estimate, palette);
    ctx.structureGroup.add(built);
  }, [config, estimate, theme]);

  useEffect(() => {
    const ctx = sceneRef.current;
    if (!ctx) return;
    const aspect = ctx.camera.aspect || 1.25;
    const next = computeCameraVectors(cameraPreset, config, aspect);
    ctx.animTargetPos = next.pos;
    ctx.animTargetLook = next.look;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cameraPreset, config.structure]);

  const activeModule = productRegistry.get(config.structure);
  const finishMeta = getFinishMeta(config.finish);
  const glazingMeta = getGlazingMeta(config.glazing);
  const loadZoneMeta = getLoadZoneMeta(config.loadZone);

  if (webglFailed) {
    return (
      <section
        className="viewport-stage viewport-fallback"
        aria-label="Architectural Specification Preview (WebGL unavailable)"
      >
        <div className="viewport-fallback-card">
          <div className="viewport-fallback-kicker">
            3D Preview Unavailable (WebGL Disabled)
          </div>
          <h2 className="viewport-fallback-title">{activeModule.label}</h2>
          <p className="viewport-fallback-desc">
            Your browser does not have an active WebGL context. All parametric
            sizing, pricing, and quote submission controls remain fully active.
          </p>
          <dl className="viewport-fallback-grid">
            <div>
              <dt>Spec Code</dt>
              <dd className="mono">{estimate.specCode}</dd>
            </div>
            <div>
              <dt>Dimensions</dt>
              <dd className="mono">
                {config.widthFt}&apos; W x {config.depthFt}&apos; D x{" "}
                {config.heightFt}&apos; H
              </dd>
            </div>
            <div>
              <dt>Coverage</dt>
              <dd className="mono">{estimate.coverageSqFt} sq ft</dd>
            </div>
            <div>
              <dt>Glazing Units</dt>
              <dd className="mono">
                {estimate.glassPanelCount} units ({estimate.bayCount} bays)
              </dd>
            </div>
            <div>
              <dt>Finish / Glazing</dt>
              <dd>
                {finishMeta.label} / {glazingMeta.label}
              </dd>
            </div>
            <div>
              <dt>Load Zone</dt>
              <dd>{loadZoneMeta.label}</dd>
            </div>
            <div>
              <dt>Illustrative ROM</dt>
              <dd className="mono">
                {formatCurrency(estimate.budgetLowUsd)} -{" "}
                {formatCurrency(estimate.budgetHighUsd)}
              </dd>
            </div>
          </dl>
        </div>
      </section>
    );
  }

  return (
    <section
      className="viewport-stage"
      aria-label="Interactive 3D Architectural Viewport"
    >
      <div ref={containerRef} className="viewport-canvas-host" />

      <div className="viewport-badge-top">
        <span className="viewport-badge-dot" aria-hidden="true" />
        <span className="viewport-badge-name">{activeModule.shortLabel}</span>
        <span className="viewport-badge-sep">·</span>
        <span className="mono">
          {config.widthFt}&apos; × {config.depthFt}&apos;
        </span>
        <span className="viewport-badge-sep">·</span>
        <span className="mono viewport-badge-price">
          {formatCompactCurrency(estimate.budgetLowUsd)}–
          {formatCompactCurrency(estimate.budgetHighUsd)}
        </span>
      </div>

      <div className="viewport-controls-bottom">
        <div
          className="camera-pills"
          role="group"
          aria-label="Camera angle presets"
        >
          {(
            [
              ["three-quarter", "3/4"],
              ["front", "Front"],
              ["top", "Top"],
            ] as const
          ).map(([id, label]) => (
            <button
              key={id}
              type="button"
              className={
                cameraPreset === id ? "camera-pill active" : "camera-pill"
              }
              onClick={() => setCameraPreset(id)}
            >
              {label}
            </button>
          ))}
        </div>
        <span className="viewport-orbit-hint">
          Drag to orbit · Scroll to zoom
        </span>
      </div>
    </section>
  );
};
