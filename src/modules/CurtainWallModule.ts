import * as THREE from "three";
import type { EngineeringEstimate, StructureConfig } from "../types/parambay";
import {
  BaseProductModule,
  FT_TO_METERS,
  type StudioMaterialPalette,
} from "./BaseProductModule";

export class CurtainWallModule extends BaseProductModule {
  readonly id = "curtain-wall" as const;
  readonly label = "Curtain-Wall Bay";
  readonly shortLabel = "Curtain Wall";
  readonly subtitle = "Double-skin diagrid & wave fins";
  readonly specPrefix = "CWAL";
  readonly baseRatePerSqFt = 184;
  readonly steelFactorPerSqFt = 16.2;
  readonly baseLeadWeeks = 10;

  estimate(config: StructureConfig): EngineeringEstimate {
    const { width, height } = this.clampDimensions(config);
    const coverageSqFt = Math.round(width * height);
    const bayCount = Math.max(2, Math.round(width / 5));
    const verticalTiers = height >= 15 ? 4 : 3;
    const glassPanelCount = bayCount * verticalTiers;

    return this.computeBaseEstimate(config, {
      coverageSqFt,
      bayCount,
      glassPanelCount,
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
    const loadScale = this.getLoadScale(config);
    const isHeavyLoad = config.loadZone !== "standard";

    const warmLedMat = this.createWarmLedMaterial(2.5);

    group.add(this.buildPlinth(W, Math.max(D, 3.2), materials));

    const wallDepth = Math.max(2.1, Math.min(D * 0.48, 2.8));
    const bayW = W / bays;
    const frontZ = 0.42;
    const diagridZ = frontZ - 0.2;
    const finZ = frontZ + 0.34;
    const baseY = 0.24;

    // 1. Architectural floor plates, recessed interior core & warm ceiling-wash glow
    const floorSlab = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.9, 0.24, wallDepth + 0.65),
      materials.wallMat
    );
    floorSlab.position.set(0, 0.12, frontZ - wallDepth / 2 - 0.08);
    floorSlab.castShadow = true;
    floorSlab.receiveShadow = true;
    group.add(floorSlab);

    const floorEdgeTrim = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.94, 0.04, 0.05),
      materials.trimMat
    );
    floorEdgeTrim.position.set(0, 0.22, frontZ + 0.24);
    group.add(floorEdgeTrim);

    // Cantilevered architectural roof slab with bronze soffit trim
    const roofSlab = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.95, 0.3, wallDepth + 0.9),
      materials.wallMat
    );
    roofSlab.position.set(0, baseY + H + 0.15, frontZ - wallDepth / 2 + 0.04);
    roofSlab.castShadow = true;
    roofSlab.receiveShadow = true;
    group.add(roofSlab);

    const roofFasciaTrim = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.99, 0.055, wallDepth + 0.94),
      materials.trimMat
    );
    roofFasciaTrim.position.set(0, baseY + H + 0.02, frontZ - wallDepth / 2 + 0.04);
    group.add(roofFasciaTrim);

    // Dark recessed interior core wall so the gallery interior reads with architectural depth
    const coreWall = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.2, H, 0.16),
      materials.wallMat
    );
    coreWall.position.set(0, baseY + H / 2, frontZ - wallDepth + 0.05);
    coreWall.receiveShadow = true;
    group.add(coreWall);

    // Recessed interior mezzanine gallery floor plate
    const mezzY = baseY + H * 0.5;
    const mezzDepth = wallDepth * 0.62;
    const mezzSlab = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.1, 0.18, mezzDepth),
      materials.wallMat
    );
    mezzSlab.position.set(0, mezzY, frontZ - wallDepth + mezzDepth / 2 + 0.12);
    mezzSlab.castShadow = true;
    mezzSlab.receiveShadow = true;
    group.add(mezzSlab);

    const mezzTrim = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.12, 0.04, 0.04),
      materials.trimMat
    );
    mezzTrim.position.set(0, mezzY, frontZ - wallDepth + mezzDepth + 0.13);
    group.add(mezzTrim);

    // Warm architectural ceiling-wash linear LED strips under roof & mezzanine slabs
    const upperLed = new THREE.Mesh(
      new THREE.BoxGeometry(W - 0.2, 0.024, 0.055),
      warmLedMat
    );
    upperLed.position.set(0, baseY + H - 0.02, frontZ - 0.72);
    group.add(upperLed);

    const lowerLed = new THREE.Mesh(
      new THREE.BoxGeometry(W - 0.2, 0.022, 0.05),
      warmLedMat
    );
    lowerLed.position.set(0, mezzY - 0.1, frontZ - 0.95);
    group.add(lowerLed);

    for (const lx of [-W * 0.26, W * 0.26]) {
      const upperGlow = new THREE.PointLight(0xffa448, 1.35, 6.8, 1.8);
      upperGlow.position.set(lx, baseY + H * 0.76, frontZ - 1.05);
      group.add(upperGlow);

      const lowerGlow = new THREE.PointLight(0xff9c3c, 1.15, 6.5, 1.8);
      lowerGlow.position.set(lx, baseY + H * 0.28, frontZ - 1.05);
      group.add(lowerGlow);
    }

    // 2. Structural steel diagrid exoskeleton behind the glazing
    const verticalTiers = config.heightFt >= 15 ? 4 : 3;
    const spandrelLowH = H * 0.2;
    const visionTotalH = H * 0.6;

    const transomYs =
      verticalTiers === 4
        ? [
            baseY,
            baseY + spandrelLowH,
            baseY + spandrelLowH + visionTotalH / 2,
            baseY + spandrelLowH + visionTotalH,
            baseY + H - 0.03,
          ]
        : [
            baseY,
            baseY + spandrelLowH,
            baseY + spandrelLowH + visionTotalH,
            baseY + H - 0.03,
          ];

    const diagChordR = 0.048 * loadScale;
    const diagNodeR = 0.088 * loadScale;

    // Diagrid lattice spanning bays x verticalTiers
    for (let i = 0; i < bays; i++) {
      const x0 = -W / 2 + i * bayW;
      const x1 = x0 + bayW;
      const xm = (x0 + x1) * 0.5;

      for (let t = 0; t < verticalTiers; t++) {
        const y0 = transomYs[t];
        const y1 = transomYs[t + 1];
        const ym = (y0 + y1) * 0.5;

        const p00 = new THREE.Vector3(x0, y0, diagridZ);
        const p10 = new THREE.Vector3(x1, y0, diagridZ);
        const p11 = new THREE.Vector3(x1, y1, diagridZ);
        const p01 = new THREE.Vector3(x0, y1, diagridZ);
        const pMid = new THREE.Vector3(xm, ym, diagridZ);

        // Diamond X-diagrid chords
        group.add(
          this.createMemberBetween(p00, pMid, diagChordR, diagChordR, materials.frameMat, 10)
        );
        group.add(
          this.createMemberBetween(p10, pMid, diagChordR, diagChordR, materials.frameMat, 10)
        );
        group.add(
          this.createMemberBetween(p11, pMid, diagChordR, diagChordR, materials.frameMat, 10)
        );
        group.add(
          this.createMemberBetween(p01, pMid, diagChordR, diagChordR, materials.frameMat, 10)
        );

        // Machined cast-steel center hub
        group.add(
          this.createNodeHub(pMid, diagNodeR * 0.92, materials.stainlessMat)
        );
      }
    }

    // Horizontal tension ring beams & corner/edge node hubs + heavy tapered base shoes
    for (let t = 0; t <= verticalTiers; t++) {
      const ty = transomYs[t];
      if (t > 0 && t < verticalTiers) {
        const ringBeam = new THREE.Mesh(
          new THREE.CylinderGeometry(
            0.032 * loadScale,
            0.032 * loadScale,
            W + 0.1,
            10
          ),
          materials.frameMat
        );
        ringBeam.rotation.z = Math.PI / 2;
        ringBeam.position.set(0, ty, diagridZ);
        ringBeam.castShadow = true;
        group.add(ringBeam);
      }

      for (let i = 0; i <= bays; i++) {
        const x = -W / 2 + i * bayW;
        group.add(
          this.createNodeHub(
            new THREE.Vector3(x, ty, diagridZ),
            diagNodeR,
            materials.frameMat
          )
        );
      }
    }

    // Heavy tapered cast-steel structural base shoes anchoring diagrid to the plinth
    for (let i = 0; i <= bays; i++) {
      const x = -W / 2 + i * bayW;
      const shoe = new THREE.Mesh(
        new THREE.CylinderGeometry(
          0.08 * loadScale,
          0.16 * loadScale,
          0.22,
          8
        ),
        materials.frameMat
      );
      shoe.position.set(x, baseY + 0.06, diagridZ);
      shoe.castShadow = true;
      group.add(shoe);

      const anchorPlate = new THREE.Mesh(
        new THREE.BoxGeometry(0.36 * loadScale, 0.03, 0.36 * loadScale),
        materials.stainlessMat
      );
      anchorPlate.position.set(x, baseY + 0.015, diagridZ);
      group.add(anchorPlate);

      // Stand-off strut tying diagrid column line to exterior mullion plane
      for (let t = 1; t < verticalTiers; t++) {
        const ty = transomYs[t];
        group.add(
          this.createMemberBetween(
            new THREE.Vector3(x, ty, diagridZ),
            new THREE.Vector3(x, ty, frontZ),
            0.022 * loadScale,
            0.022 * loadScale,
            materials.stainlessMat,
            8
          )
        );
      }
    }

    // 3. Unitized curtain-wall mullions, transoms & exact 1:1 glazing panels
    const mullionW = 0.062 * loadScale;
    const mullionD = 0.16 * loadScale;

    for (let i = 0; i <= bays; i++) {
      const x = -W / 2 + i * bayW;
      const mullion = new THREE.Mesh(
        new THREE.BoxGeometry(mullionW, H, mullionD),
        materials.frameMat
      );
      mullion.position.set(x, baseY + H / 2, frontZ);
      mullion.castShadow = true;
      group.add(mullion);
    }

    for (const ty of transomYs) {
      const transom = new THREE.Mesh(
        new THREE.BoxGeometry(W + mullionW, 0.064, mullionD * 0.92),
        materials.frameMat
      );
      transom.position.set(0, ty, frontZ);
      transom.castShadow = true;
      group.add(transom);
    }

    // Clear architectural vision glass so the structural steel diagrid & warm floor plates read cleanly
    const visionGlassMat = new THREE.MeshPhysicalMaterial({
      color: materials.glassMat.color.clone(),
      transparent: true,
      opacity: 0.34,
      roughness: Math.max(0.04, materials.glassMat.roughness),
      metalness: 0.08,
      reflectivity: 0.95,
      clearcoat: 1.0,
      clearcoatRoughness: 0.04,
      envMapIntensity: 1.35,
      side: THREE.DoubleSide,
    });

    // Exact 1:1 glazing-panel count matching estimate.glassPanelCount (bays * verticalTiers)
    for (let i = 0; i < bays; i++) {
      const cx = -W / 2 + (i + 0.5) * bayW;
      const paneW = bayW - mullionW - 0.018;

      for (let t = 0; t < verticalTiers; t++) {
        const y0 = transomYs[t];
        const y1 = transomYs[t + 1];
        const tierH = y1 - y0 - 0.068;
        const isSpandrel = t === 0 || t === verticalTiers - 1;

        const pane = new THREE.Mesh(
          new THREE.BoxGeometry(paneW, tierH, isSpandrel ? 0.032 : 0.028),
          isSpandrel ? materials.spandrelMat : visionGlassMat
        );
        pane.name = "glazing-panel";
        pane.position.set(cx, (y0 + y1) * 0.5, frontZ + 0.035);
        group.add(pane);
      }
    }

    // 4. Parametrically sculpted undulating vertical Brise-Soleil fins on exterior face
    // Mounted proud via stainless steel outrigger standoff brackets
    const finCount = Math.max(bays * 2 + 1, 11);
    const finH = H + 0.16;

    for (let f = 0; f < finCount; f++) {
      const t = finCount > 1 ? f / (finCount - 1) : 0.5;
      const fx = -W / 2 + t * W;

      // Smooth parametric harmonic rotation wave & depth taper across the facade
      const waveAngle = Math.sin(t * Math.PI * 2.0 - 0.55) * 0.64;
      const finDepth = (0.2 + 0.14 * Math.sin(t * Math.PI)) * (isHeavyLoad ? 1.08 : 1.0);
      const finThickness = 0.032 * loadScale;

      // Sculpted beveled aerodynamic fin profile via ExtrudeGeometry
      const shape = new THREE.Shape();
      const hw = finThickness * 0.5;
      const hd = finDepth * 0.5;
      shape.moveTo(0, -hd);
      shape.lineTo(hw, -hd * 0.55);
      shape.lineTo(hw * 0.85, hd * 0.65);
      shape.lineTo(0, hd);
      shape.lineTo(-hw * 0.85, hd * 0.65);
      shape.lineTo(-hw, -hd * 0.55);
      shape.closePath();

      const finGeo = new THREE.ExtrudeGeometry(shape, {
        depth: finH,
        bevelEnabled: false,
      });
      // Orient extrusion along Y axis and center vertically
      finGeo.rotateX(-Math.PI / 2);
      finGeo.translate(0, -finH * 0.5, 0);

      const finMesh = new THREE.Mesh(
        finGeo,
        f % 2 === 0 ? materials.frameMat : materials.trimMat
      );
      finMesh.position.set(fx, baseY + H / 2, finZ);
      finMesh.rotation.y = waveAngle;
      finMesh.castShadow = true;
      finMesh.receiveShadow = true;
      group.add(finMesh);

      // Machined stainless outrigger standoff brackets at top, mid, and bottom transoms
      for (const ty of [transomYs[0] + 0.18, transomYs[Math.floor(verticalTiers / 2)], transomYs[verticalTiers] - 0.12]) {
        const bracket = this.createMemberBetween(
          new THREE.Vector3(fx, ty, frontZ + 0.06),
          new THREE.Vector3(fx, ty, finZ - 0.02),
          0.014 * loadScale,
          0.012 * loadScale,
          materials.stainlessMat,
          8
        );
        group.add(bracket);

        const clamp = new THREE.Mesh(
          new THREE.CylinderGeometry(0.024, 0.024, 0.04, 10),
          materials.stainlessMat
        );
        clamp.position.set(fx, ty, finZ);
        group.add(clamp);
      }
    }

    // Horizontal stainless wind-stabilizer tie-rod across fins (plus second rod on heavy load zones)
    const tieHeights = isHeavyLoad
      ? [baseY + H * 0.34, baseY + H * 0.66]
      : [baseY + H * 0.5];
    for (const tieY of tieHeights) {
      const tieRod = new THREE.Mesh(
        new THREE.CylinderGeometry(
          0.013 * loadScale,
          0.013 * loadScale,
          W + 0.14,
          10
        ),
        materials.stainlessMat
      );
      tieRod.rotation.z = Math.PI / 2;
      tieRod.position.set(0, tieY, finZ);
      group.add(tieRod);
    }

    return group;
  }
}
