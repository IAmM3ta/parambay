import * as THREE from "three";
import type { EngineeringEstimate, StructureConfig } from "../types/parambay";
import {
  BaseProductModule,
  FT_TO_METERS,
  type StudioMaterialPalette,
} from "./BaseProductModule";

export class PavilionModule extends BaseProductModule {
  readonly id = "pavilion" as const;
  readonly label = "Architectural Pavilion";
  readonly shortLabel = "Pavilion";
  readonly subtitle = "Parabolic space-frame & Y-columns";
  readonly specPrefix = "PAVL";
  readonly baseRatePerSqFt = 210;
  readonly steelFactorPerSqFt = 19.4;
  readonly baseLeadWeeks = 12;

  estimate(config: StructureConfig): EngineeringEstimate {
    const { width, depth } = this.clampDimensions(config);
    const coverageSqFt = Math.round(width * depth);
    const bayCount = Math.max(2, Math.round(width / 6));
    const roofRows = Math.max(2, Math.round(depth / 6));
    const glassPanelCount = bayCount * roofRows;

    return this.computeBaseEstimate(config, {
      coverageSqFt,
      bayCount,
      glassPanelCount,
      glassAreaMultiplier: 1.08,
    });
  }

  buildGeometry(
    config: StructureConfig,
    estimate: EngineeringEstimate,
    materials: StudioMaterialPalette
  ): THREE.Group {
    const group = new THREE.Group();
    const W = config.widthFt * FT_TO_METERS;
    const D = config.depthFt * FT_TO_METERS;
    const H = config.heightFt * FT_TO_METERS;
    const bays = estimate.bayCount;
    const roofRows = Math.max(2, Math.round(config.depthFt / 6));
    const loadScale = this.getLoadScale(config);
    const isHeavyLoad = config.loadZone !== "standard";

    const warmLedMat = this.createWarmLedMaterial(2.6);
    const louverMat = this.createAcousticLouverMaterial();

    group.add(this.buildPlinth(W, D, materials));

    // 1. Elevated architectural terrace floor with bronze perimeter reveal
    const deckH = 0.14;
    const pavFloor = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.9, deckH, D + 0.9),
      materials.wallMat
    );
    pavFloor.position.set(0, deckH / 2, 0);
    pavFloor.receiveShadow = true;
    pavFloor.castShadow = true;
    group.add(pavFloor);

    // Perimeter bronze reveal band strictly below deck top plane (zero z-fighting)
    const deckTrim = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.95, 0.034, D + 0.95),
      materials.trimMat
    );
    deckTrim.position.set(0, 0.022, 0);
    group.add(deckTrim);

    // 2. Doubly-curved parabolic vault surface definition
    // x in [-W/2, W/2], z in [-D/2, D/2]
    const vaultRise = Math.min(D * 0.28, 1.85);
    const crownSwell = Math.min(W * 0.032, 0.26);
    const eaveY = deckH + H * 0.86;

    const yVault = (x: number, z: number) => {
      const u = W > 0 ? x / (W * 0.5) : 0;
      const v = D > 0 ? z / (D * 0.5) : 0;
      return eaveY + vaultRise * (1 - v * v) + crownSwell * (1 - u * u);
    };

    const bayW = W / bays;
    const rowD = D / roofRows;

    // 3. Branching Architectural Steel Y-Columns (Tree Columns)
    // Placed cleanly along front & back eaves with 4-way diagonal branches into the vault ring
    const treeCount = Math.max(2, Math.min(bays + 1, 5));
    const trunkBotR = 0.115 * loadScale;
    const trunkTopR = 0.088 * loadScale;
    const branchR = 0.048 * loadScale;
    const branchY = deckH + H * 0.5;

    for (let c = 0; c < treeCount; c++) {
      const frac = treeCount > 1 ? c / (treeCount - 1) : 0.5;
      const cx = -W * 0.44 + frac * (W * 0.88);

      for (const side of [-1, 1]) {
        const cz = side * (D * 0.5 - 0.22);

        // Heavy octagonal cast-steel base plate + stainless anchor collar
        const octBase = new THREE.Mesh(
          new THREE.CylinderGeometry(
            trunkBotR * 1.9,
            trunkBotR * 2.15,
            0.055,
            8
          ),
          materials.frameMat
        );
        octBase.position.set(cx, deckH + 0.0275, cz);
        octBase.castShadow = true;
        group.add(octBase);

        const baseCollar = new THREE.Mesh(
          new THREE.CylinderGeometry(
            trunkBotR * 1.35,
            trunkBotR * 1.5,
            0.08,
            12
          ),
          materials.stainlessMat
        );
        baseCollar.position.set(cx, deckH + 0.09, cz);
        group.add(baseCollar);

        // Tapered sculpted steel trunk
        const trunkStart = new THREE.Vector3(cx, deckH + 0.05, cz);
        const trunkEnd = new THREE.Vector3(cx, branchY, cz);
        group.add(
          this.createMemberBetween(
            trunkStart,
            trunkEnd,
            trunkBotR,
            trunkTopR,
            materials.frameMat,
            12
          )
        );

        // Machined cast-steel branching collar hub
        group.add(
          this.createNodeHub(
            trunkEnd,
            trunkTopR * 1.55,
            materials.stainlessMat
          )
        );

        // 4-way diagonal branching struts splaying into the roof eave & interior vault nodes
        const spreadX = Math.min(bayW * 0.52, W * 0.17);
        const innerZ = cz - side * Math.min(rowD * 0.72, D * 0.24);
        const outerZ = side * (D * 0.5);

        const targets = [
          new THREE.Vector3(
            Math.max(-W / 2, cx - spreadX),
            yVault(Math.max(-W / 2, cx - spreadX), outerZ),
            outerZ
          ),
          new THREE.Vector3(
            Math.min(W / 2, cx + spreadX),
            yVault(Math.min(W / 2, cx + spreadX), outerZ),
            outerZ
          ),
          new THREE.Vector3(
            Math.max(-W / 2, cx - spreadX * 0.65),
            yVault(Math.max(-W / 2, cx - spreadX * 0.65), innerZ),
            innerZ
          ),
          new THREE.Vector3(
            Math.min(W / 2, cx + spreadX * 0.65),
            yVault(Math.min(W / 2, cx + spreadX * 0.65), innerZ),
            innerZ
          ),
        ];

        for (const target of targets) {
          group.add(
            this.createMemberBetween(
              trunkEnd,
              target,
              branchR * 1.15,
              branchR * 0.85,
              materials.frameMat,
              10
            )
          );
          group.add(
            this.createNodeHub(
              target,
              branchR * 1.35,
              materials.stainlessMat
            )
          );
        }
      }
    }

    // 4. True Triangulated Parabolic Space-Frame Vault
    const archR = 0.044 * loadScale;
    const purlinR = 0.032 * loadScale;
    const diagR = 0.024 * loadScale;
    const lowerChordOffset = 0.24 * loadScale;

    // Precompute upper vault grid vertices (bays + 1) x (roofRows + 1)
    const grid: THREE.Vector3[][] = [];
    for (let i = 0; i <= bays; i++) {
      const col: THREE.Vector3[] = [];
      const x = -W / 2 + i * bayW;
      for (let r = 0; r <= roofRows; r++) {
        const z = -D / 2 + r * rowD;
        col.push(new THREE.Vector3(x, yVault(x, z), z));
      }
      grid.push(col);
    }

    // Primary curved transverse parabolic arches (TubeGeometry) + underslung space-frame chord
    for (let i = 0; i <= bays; i++) {
      const x = -W / 2 + i * bayW;
      const archSamples: THREE.Vector3[] = [];
      const lowerSamples: THREE.Vector3[] = [];
      const steps = Math.max(12, roofRows * 4);

      for (let s = 0; s <= steps; s++) {
        const z = -D / 2 + (s / steps) * D;
        const y = yVault(x, z);
        archSamples.push(new THREE.Vector3(x, y, z));
        // Lower space-frame chord tapers to meet upper chord at eaves
        const v = D > 0 ? z / (D * 0.5) : 0;
        const depthFactor = Math.max(0.15, 1 - v * v);
        lowerSamples.push(
          new THREE.Vector3(x, y - lowerChordOffset * depthFactor, z)
        );
      }

      const upperArch = new THREE.Mesh(
        new THREE.TubeGeometry(
          new THREE.CatmullRomCurve3(archSamples),
          24,
          archR,
          10,
          false
        ),
        materials.frameMat
      );
      upperArch.castShadow = true;
      group.add(upperArch);

      const lowerArch = new THREE.Mesh(
        new THREE.TubeGeometry(
          new THREE.CatmullRomCurve3(lowerSamples),
          20,
          archR * 0.68,
          8,
          false
        ),
        materials.frameMat
      );
      lowerArch.castShadow = true;
      group.add(lowerArch);

      // Space-frame web struts connecting upper and lower parabolic chords
      for (let r = 0; r < roofRows; r++) {
        const z0 = -D / 2 + r * rowD;
        const z1 = z0 + rowD;
        const zm = (z0 + z1) * 0.5;
        const vm = D > 0 ? zm / (D * 0.5) : 0;
        const lowerMid = new THREE.Vector3(
          x,
          yVault(x, zm) - lowerChordOffset * Math.max(0.18, 1 - vm * vm),
          zm
        );
        group.add(
          this.createMemberBetween(
            grid[i][r],
            lowerMid,
            diagR * 0.85,
            diagR * 0.85,
            materials.stainlessMat,
            8
          )
        );
        group.add(
          this.createMemberBetween(
            grid[i][r + 1],
            lowerMid,
            diagR * 0.85,
            diagR * 0.85,
            materials.stainlessMat,
            8
          )
        );
        group.add(
          this.createNodeHub(lowerMid, 0.036 * loadScale, materials.frameMat)
        );
      }
    }

    // Longitudinal curved purlins & perimeter eave ring beams
    for (let r = 0; r <= roofRows; r++) {
      const z = -D / 2 + r * rowD;
      const isEave = r === 0 || r === roofRows;
      const samples: THREE.Vector3[] = [];
      const steps = Math.max(10, bays * 3);
      for (let s = 0; s <= steps; s++) {
        const x = -W / 2 + (s / steps) * W;
        samples.push(new THREE.Vector3(x, yVault(x, z), z));
      }
      const tube = new THREE.Mesh(
        new THREE.TubeGeometry(
          new THREE.CatmullRomCurve3(samples),
          20,
          isEave ? archR * 1.15 : purlinR,
          10,
          false
        ),
        materials.frameMat
      );
      tube.castShadow = true;
      group.add(tube);
    }

    // Triangulated diagrid ribs + machined metallic vertex node spheres at every intersection
    for (let i = 0; i <= bays; i++) {
      for (let r = 0; r <= roofRows; r++) {
        group.add(
          this.createNodeHub(
            grid[i][r],
            0.058 * loadScale,
            materials.stainlessMat
          )
        );
      }
    }

    for (let i = 0; i < bays; i++) {
      for (let r = 0; r < roofRows; r++) {
        const p00 = grid[i][r];
        const p10 = grid[i + 1][r];
        const p11 = grid[i + 1][r + 1];
        const p01 = grid[i][r + 1];

        const cx = (p00.x + p10.x) * 0.5;
        const cz = (p00.z + p01.z) * 0.5;
        const pCenter = new THREE.Vector3(cx, yVault(cx, cz), cz);

        // X-diagrid space-frame ribs
        group.add(
          this.createMemberBetween(p00, pCenter, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createMemberBetween(p10, pCenter, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createMemberBetween(p11, pCenter, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createMemberBetween(p01, pCenter, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createNodeHub(
            pCenter,
            (isHeavyLoad ? 0.054 : 0.046) * loadScale,
            materials.stainlessMat
          )
        );
      }
    }

    // 5. Faceted Curved Skylight Glass Panels (exact 1:1 parity with estimate.glassPanelCount)
    // Compensate for parabolic chord sag so faceted glass floats cleanly above the space-frame diagrid
    const chordSag = vaultRise * Math.pow(rowD / Math.max(0.5, D), 2);
    const glassLift = chordSag + 0.125;
    const inset = 0.03;

    const skylightGlassMat = new THREE.MeshPhysicalMaterial({
      color: materials.glassMat.color.clone(),
      transparent: true,
      opacity: 0.42,
      roughness: Math.max(0.05, materials.glassMat.roughness),
      metalness: 0.08,
      reflectivity: 0.96,
      clearcoat: 1.0,
      clearcoatRoughness: 0.04,
      envMapIntensity: 1.45,
      side: THREE.DoubleSide,
    });

    for (let i = 0; i < bays; i++) {
      for (let r = 0; r < roofRows; r++) {
        const x0 = -W / 2 + i * bayW + inset;
        const x1 = -W / 2 + (i + 1) * bayW - inset;
        const z0 = -D / 2 + r * rowD + inset;
        const z1 = -D / 2 + (r + 1) * rowD - inset;

        const g00 = new THREE.Vector3(x0, yVault(x0, z0) + glassLift, z0);
        const g10 = new THREE.Vector3(x1, yVault(x1, z0) + glassLift, z0);
        const g11 = new THREE.Vector3(x1, yVault(x1, z1) + glassLift, z1);
        const g01 = new THREE.Vector3(x0, yVault(x0, z1) + glassLift, z1);

        group.add(
          this.createQuadGlassPanel(
            g00,
            g01,
            g11,
            g10,
            0.026,
            skylightGlassMat,
            "glazing-panel"
          )
        );
      }
    }

    // Stainless stand-off pins connecting vault node hubs to the skylight glass plane
    for (let i = 0; i <= bays; i++) {
      for (let r = 0; r <= roofRows; r++) {
        const p = grid[i][r];
        group.add(
          this.createMemberBetween(
            p,
            new THREE.Vector3(p.x, p.y + glassLift - 0.015, p.z),
            0.016,
            0.014,
            materials.stainlessMat,
            8
          )
        );
      }
    }

    // 6. Rhythmic Perimeter Architectural Acoustic Louvers (back edge + partial side flanks)
    const backZ = -D / 2 + 0.08;
    const backFinCount = Math.max(12, Math.round(config.widthFt * 0.95));

    // Top & bottom bronze channel tracks for rear acoustic screen
    const bottomTrack = new THREE.Mesh(
      new THREE.BoxGeometry(W - 0.16, 0.045, 0.18),
      materials.trimMat
    );
    bottomTrack.position.set(0, deckH + 0.022, backZ);
    group.add(bottomTrack);

    for (let f = 1; f < backFinCount; f++) {
      const fx = -W / 2 + (f / backFinCount) * W;
      const finTopY = yVault(fx, backZ) - 0.08;
      const finH = Math.max(0.8, finTopY - (deckH + 0.04));
      const fin = new THREE.Mesh(
        new THREE.BoxGeometry(0.036, finH, 0.2),
        louverMat
      );
      fin.position.set(fx, deckH + 0.04 + finH / 2, backZ);
      fin.rotation.y = 0.26;
      fin.castShadow = true;
      fin.receiveShadow = true;
      group.add(fin);
    }

    // Partial rhythmic acoustic louver flanks wrapping 32% of left & right rear sides
    const flankDepth = D * 0.32;
    const flankFins = Math.max(4, Math.round(flankDepth / 0.34));
    for (const side of [-1, 1]) {
      const sx = side * (W / 2 - 0.08);
      for (let f = 1; f <= flankFins; f++) {
        const fz = -D / 2 + (f / (flankFins + 1)) * flankDepth;
        const finTopY = yVault(sx, fz) - 0.24;
        const finH = Math.max(0.8, finTopY - (deckH + 0.04));
        const fin = new THREE.Mesh(
          new THREE.BoxGeometry(0.2, finH, 0.036),
          louverMat
        );
        fin.position.set(sx, deckH + 0.04 + finH / 2, fz);
        fin.rotation.y = side * 0.24;
        fin.castShadow = true;
        group.add(fin);
      }
    }

    // 7. Sculpted Low Honed-Stone Architectural Gallery Plinth with Warm Recessed Cove Lighting
    const plinthW = Math.min(W * 0.42, 2.9);
    const plinthD = Math.min(D * 0.24, 0.92);
    const plinthTopH = 0.34;
    const kickH = 0.11;

    // Recessed dark shadow-kick base
    const kickBase = new THREE.Mesh(
      new THREE.BoxGeometry(plinthW - 0.18, kickH, plinthD - 0.18),
      materials.darkRevealMat
    );
    kickBase.position.set(0, deckH + kickH / 2, 0.18);
    group.add(kickBase);

    // Warm recessed linear LED cove strip glowing around the plinth base
    const coveStrip = new THREE.Mesh(
      new THREE.BoxGeometry(plinthW - 0.12, 0.024, plinthD - 0.12),
      warmLedMat
    );
    coveStrip.position.set(0, deckH + kickH - 0.015, 0.18);
    group.add(coveStrip);

    // Cantilevered honed-stone monolith gallery bench/plinth top
    const monolithTop = new THREE.Mesh(
      new THREE.BoxGeometry(plinthW, plinthTopH, plinthD),
      materials.travertineMat
    );
    monolithTop.position.set(0, deckH + kickH + plinthTopH / 2, 0.18);
    monolithTop.castShadow = true;
    monolithTop.receiveShadow = true;
    group.add(monolithTop);

    // Warm recessed bronze inlay trim on top edge
    const monolithTrim = new THREE.Mesh(
      new THREE.BoxGeometry(plinthW + 0.02, 0.02, plinthD + 0.02),
      materials.trimMat
    );
    monolithTrim.position.set(0, deckH + kickH + 0.012, 0.18);
    group.add(monolithTrim);

    // Subtle warm gallery uplight from the recessed cove
    const coveLight = new THREE.PointLight(0xffb868, 2.9, 8.0, 1.7);
    coveLight.position.set(0, deckH + kickH + 0.48, 0.18);
    group.add(coveLight);

    return group;
  }
}
