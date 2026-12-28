import * as THREE from "three";
import type { EngineeringEstimate, StructureConfig } from "../types/parambay";
import {
  BaseProductModule,
  FT_TO_METERS,
  type StudioMaterialPalette,
} from "./BaseProductModule";

export class CanopyModule extends BaseProductModule {
  readonly id = "canopy" as const;
  readonly label = "Cantilevered Canopy";
  readonly shortLabel = "Canopy";
  readonly subtitle = "Cambered wing truss & diagrid glass";
  readonly specPrefix = "CNPY";
  readonly baseRatePerSqFt = 158;
  readonly steelFactorPerSqFt = 14.5;
  readonly baseLeadWeeks = 8;

  estimate(config: StructureConfig): EngineeringEstimate {
    const { width, depth } = this.clampDimensions(config);
    const coverageSqFt = Math.round(width * depth);
    const bayCount = Math.max(2, Math.round(width / 6));
    const depthRows = Math.max(2, Math.round(depth / 5));
    const glassPanelCount = bayCount * depthRows;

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
    const depthRows = Math.max(2, Math.round(config.depthFt / 5));
    const loadScale = this.getLoadScale(config);
    const isHeavyLoad = config.loadZone !== "standard";

    const warmLedMat = this.createWarmLedMaterial(2.6);
    const lobbyInteriorMat = new THREE.MeshStandardMaterial({
      color: 0x261d15,
      emissive: new THREE.Color(0xc87a2e),
      emissiveIntensity: 0.42,
      roughness: 0.65,
      metalness: 0.15,
    });

    group.add(this.buildPlinth(W, D, materials));

    const wallZ = -D / 2 - 0.24;
    const wallFaceZ = wallZ + 0.24;
    const wallW = W + 2.4;
    const wallH = H + Math.max(2.35, D * 0.48);

    // Dark board-formed architectural concrete facade wall
    const wall = new THREE.Mesh(
      new THREE.BoxGeometry(wallW, wallH, 0.48),
      materials.wallMat
    );
    wall.position.set(0, wallH / 2, wallZ);
    wall.castShadow = true;
    wall.receiveShadow = true;
    group.add(wall);

    // Cantilevered architectural metal coping with bronze drip edge
    const coping = new THREE.Mesh(
      new THREE.BoxGeometry(wallW + 0.14, 0.1, 0.58),
      materials.frameMat
    );
    coping.position.set(0, wallH + 0.05, wallZ + 0.02);
    coping.castShadow = true;
    group.add(coping);

    const copingTrim = new THREE.Mesh(
      new THREE.BoxGeometry(wallW + 0.16, 0.028, 0.6),
      materials.trimMat
    );
    copingTrim.position.set(0, wallH - 0.01, wallZ + 0.02);
    group.add(copingTrim);

    // Horizontal architectural board-form shadow reveals
    for (let ry = 0.95; ry < wallH - 0.25; ry += 0.95) {
      const reveal = new THREE.Mesh(
        new THREE.BoxGeometry(wallW + 0.01, 0.018, 0.02),
        materials.trimMat
      );
      reveal.position.set(0, ry, wallFaceZ + 0.005);
      group.add(reveal);
    }

    // Recessed bronze-framed double glass entrance vestibule with warm interior lobby glow
    const portalW = Math.min(W * 0.58, 4.9);
    const portalH = Math.min(H * 0.8, 3.05);

    // Outer bronze surround box projecting slightly from facade
    const surroundDepth = 0.24;
    const outerFrameTop = new THREE.Mesh(
      new THREE.BoxGeometry(portalW + 0.34, 0.14, surroundDepth),
      materials.trimMat
    );
    outerFrameTop.position.set(
      0,
      portalH + 0.07,
      wallFaceZ + surroundDepth * 0.35
    );
    outerFrameTop.castShadow = true;
    group.add(outerFrameTop);

    for (const side of [-1, 1]) {
      const jamb = new THREE.Mesh(
        new THREE.BoxGeometry(0.14, portalH + 0.14, surroundDepth),
        materials.trimMat
      );
      jamb.position.set(
        side * (portalW / 2 + 0.1),
        (portalH + 0.14) / 2,
        wallFaceZ + surroundDepth * 0.35
      );
      jamb.castShadow = true;
      group.add(jamb);
    }

    // Deep recessed warm architectural lobby interior behind the portal doors
    const lobbyBack = new THREE.Mesh(
      new THREE.BoxGeometry(portalW - 0.04, portalH - 0.04, 0.025),
      lobbyInteriorMat
    );
    lobbyBack.position.set(0, portalH / 2, wallFaceZ + 0.015);
    group.add(lobbyBack);

    // Recessed warm soffit light bar inside the vestibule header
    const vestibuleStrip = new THREE.Mesh(
      new THREE.BoxGeometry(portalW - 0.16, 0.03, 0.07),
      warmLedMat
    );
    vestibuleStrip.position.set(0, portalH - 0.03, wallFaceZ + 0.13);
    group.add(vestibuleStrip);

    // Subtle warm lobby point light (no shadow map allocation -> zero shader bloat)
    const lobbyLight = new THREE.PointLight(0xffa94d, 1.6, 6.5, 1.8);
    lobbyLight.position.set(0, portalH * 0.78, wallFaceZ + 0.55);
    group.add(lobbyLight);

    // Dark architectural entrance glass doors with bronze transoms over the warm lobby
    const doorW = (portalW - 0.14) / 2;
    const doorGlassMat = new THREE.MeshPhysicalMaterial({
      color: 0x2a241e,
      transparent: true,
      opacity: 0.64,
      roughness: 0.08,
      metalness: 0.25,
      clearcoat: 1.0,
      clearcoatRoughness: 0.04,
      envMapIntensity: 1.35,
    });
    for (const side of [-1, 1]) {
      const doorGlass = new THREE.Mesh(
        new THREE.BoxGeometry(doorW, portalH - 0.06, 0.028),
        doorGlassMat
      );
      doorGlass.position.set(
        side * (doorW / 2 + 0.03),
        portalH / 2,
        wallFaceZ + 0.08
      );
      group.add(doorGlass);

      // Horizontal transom rail across door
      const rail = new THREE.Mesh(
        new THREE.BoxGeometry(doorW, 0.038, 0.055),
        materials.darkRevealMat
      );
      rail.position.set(
        side * (doorW / 2 + 0.03),
        portalH * 0.74,
        wallFaceZ + 0.085
      );
      group.add(rail);

      // Tall brushed stainless architectural pull bar
      const pull = new THREE.Mesh(
        new THREE.CylinderGeometry(0.013, 0.013, 1.15, 10),
        materials.stainlessMat
      );
      pull.position.set(side * 0.14, 1.28, wallFaceZ + 0.15);
      group.add(pull);
    }

    const centerMullion = new THREE.Mesh(
      new THREE.BoxGeometry(0.055, portalH, 0.11),
      materials.frameMat
    );
    centerMullion.position.set(0, portalH / 2, wallFaceZ + 0.09);
    group.add(centerMullion);

    // Structural rear wall ledger beam + warm linear LED wall-wash soffit strip
    const ledgerH = 0.22 * loadScale;
    const ledger = new THREE.Mesh(
      new THREE.BoxGeometry(W + 0.36, ledgerH, 0.18),
      materials.frameMat
    );
    ledger.position.set(0, H, wallFaceZ + 0.09);
    ledger.castShadow = true;
    group.add(ledger);

    const wallWashLed = new THREE.Mesh(
      new THREE.BoxGeometry(W - 0.15, 0.022, 0.045),
      warmLedMat
    );
    wallWashLed.position.set(0, H - ledgerH * 0.5 - 0.015, wallFaceZ + 0.12);
    group.add(wallWashLed);

    for (const lx of [-W * 0.28, W * 0.28]) {
      const soffitGlow = new THREE.PointLight(0xffb866, 1.85, 6.2, 1.8);
      soffitGlow.position.set(lx, H - 0.28, wallFaceZ + 0.38);
      group.add(soffitGlow);
    }

    // Sweeping upward-cantilevered cambered wing profile
    // u in [0, 1]: u = 0 at facade (z = -D/2), u = 1 at leading knife-edge (z = +D/2)
    const wingLift = D * 0.25;
    const rootDepth = Math.min(0.76, 0.52 + D * 0.055) * loadScale;
    const tipDepth = 0.042;

    const zAt = (u: number) => -D / 2 + u * D;
    const yTopAt = (u: number) =>
      H + 0.06 + wingLift * Math.pow(u, 1.15) + Math.sin(u * Math.PI) * (D * 0.065);
    const yBotAt = (u: number) => {
      const top = yTopAt(u);
      const depthAtU =
        tipDepth + (rootDepth - tipDepth) * Math.pow(1 - u, 1.35);
      return top - depthAtU;
    };

    const bayW = W / bays;
    const ribStations = Math.max(5, depthRows * 2);
    const chordR = 0.036 * loadScale;
    const lowerChordR = 0.031 * loadScale;
    const webR = 0.019 * loadScale;

    // 1. Dual-chord open-web arched truss ribs + wall clevis tension masts
    for (let i = 0; i <= bays; i++) {
      const x = -W / 2 + i * bayW;

      const topPts: THREE.Vector3[] = [];
      const botPts: THREE.Vector3[] = [];
      for (let s = 0; s <= ribStations; s++) {
        const u = s / ribStations;
        topPts.push(new THREE.Vector3(x, yTopAt(u), zAt(u)));
        botPts.push(new THREE.Vector3(x, yBotAt(u), zAt(u)));
      }

      const topCurve = new THREE.CatmullRomCurve3(topPts);
      const botCurve = new THREE.CatmullRomCurve3(botPts);

      const topChord = new THREE.Mesh(
        new THREE.TubeGeometry(topCurve, 20, chordR, 10, false),
        materials.frameMat
      );
      topChord.castShadow = true;
      group.add(topChord);

      const botChord = new THREE.Mesh(
        new THREE.TubeGeometry(botCurve, 20, lowerChordR, 10, false),
        materials.frameMat
      );
      botChord.castShadow = true;
      group.add(botChord);

      // Triangulated Warren-truss diagonal web struts + machined stainless chord nodes
      for (let s = 0; s < ribStations; s++) {
        const tA = topPts[s];
        const tB = topPts[s + 1];
        const bA = botPts[s];
        const bB = botPts[s + 1];

        // Vertical post at root and alternating diagonals
        if (s === 0) {
          group.add(
            this.createMemberBetween(bA, tA, webR * 1.2, webR * 1.2, materials.frameMat, 8)
          );
        }
        const diagStart = s % 2 === 0 ? bA : tA;
        const diagEnd = s % 2 === 0 ? tB : bB;
        group.add(
          this.createMemberBetween(diagStart, diagEnd, webR, webR, materials.frameMat, 8)
        );
        // Counter-diagonal on heavy load zones for visible structural reinforcement
        if (isHeavyLoad) {
          const counterStart = s % 2 === 0 ? tA : bA;
          const counterEnd = s % 2 === 0 ? bB : tB;
          group.add(
            this.createMemberBetween(
              counterStart,
              counterEnd,
              webR * 0.78,
              webR * 0.78,
              materials.stainlessMat,
              8
            )
          );
        }

        if (s > 0) {
          group.add(
            this.createNodeHub(tA, chordR * 1.38, materials.stainlessMat)
          );
          group.add(
            this.createNodeHub(bA, lowerChordR * 1.32, materials.frameMat)
          );
        }
      }

      // Machined root wall-shoe bracket
      const rootShoe = new THREE.Mesh(
        new THREE.BoxGeometry(0.14 * loadScale, rootDepth + 0.14, 0.16),
        materials.frameMat
      );
      rootShoe.position.set(
        x,
        (yTopAt(0) + yBotAt(0)) * 0.5,
        wallFaceZ + 0.08
      );
      rootShoe.castShadow = true;
      group.add(rootShoe);

      // Wall clevis assembly + sculpted V-twin stainless tension masts
      const mastAnchorY = H + Math.min(1.85, D * 0.44);
      const anchorPos = new THREE.Vector3(x, mastAnchorY, wallFaceZ + 0.1);

      const clevisPlate = new THREE.Mesh(
        new THREE.BoxGeometry(0.16, 0.28, 0.05),
        materials.stainlessMat
      );
      clevisPlate.position.set(x, mastAnchorY, wallFaceZ + 0.025);
      group.add(clevisPlate);

      const clevisPin = new THREE.Mesh(
        new THREE.CylinderGeometry(0.028, 0.028, 0.14, 12),
        materials.stainlessMat
      );
      clevisPin.rotation.z = Math.PI / 2;
      clevisPin.position.copy(anchorPos);
      group.add(clevisPin);

      // Twin tension rods to mid-span and outer cantilever nodes
      for (const pickupU of [0.54, 0.86]) {
        const pickup = new THREE.Vector3(
          x,
          yTopAt(pickupU) + 0.03,
          zAt(pickupU)
        );
        group.add(
          this.createRodBetween(
            anchorPos,
            pickup,
            0.015 * loadScale,
            materials.stainlessMat
          )
        );
        group.add(
          this.createNodeHub(pickup, 0.044 * loadScale, materials.stainlessMat)
        );
      }
    }

    // 2. Knife-edge leading fascia bullnose + rear header purlin
    const tipY = yTopAt(1);
    const tipZ = zAt(1);
    const fascia = new THREE.Mesh(
      new THREE.CylinderGeometry(0.034 * loadScale, 0.042 * loadScale, W + 0.24, 10),
      materials.frameMat
    );
    fascia.rotation.z = Math.PI / 2;
    fascia.position.set(0, tipY - 0.01, tipZ + 0.02);
    fascia.castShadow = true;
    group.add(fascia);

    // 3. Triangulated diagrid purlin lattice + cast node hubs across every bay & depth row
    const purlinR = 0.024 * loadScale;
    const diagR = 0.018 * loadScale;

    for (let r = 0; r <= depthRows; r++) {
      const u = r / depthRows;
      const y = yTopAt(u);
      const z = zAt(u);
      if (r > 0 && r < depthRows) {
        const purlin = new THREE.Mesh(
          new THREE.CylinderGeometry(purlinR, purlinR, W + 0.08, 10),
          materials.frameMat
        );
        purlin.rotation.z = Math.PI / 2;
        purlin.position.set(0, y, z);
        purlin.castShadow = true;
        group.add(purlin);
      }

      // Cast node spheres at every rib/row intersection
      for (let i = 0; i <= bays; i++) {
        const x = -W / 2 + i * bayW;
        group.add(
          this.createNodeHub(
            new THREE.Vector3(x, y, z),
            0.048 * loadScale,
            materials.stainlessMat
          )
        );
      }
    }

    // Criss-crossing diagrid lattice within each bay-row cell
    for (let i = 0; i < bays; i++) {
      const x0 = -W / 2 + i * bayW;
      const x1 = x0 + bayW;
      const xm = (x0 + x1) * 0.5;
      for (let r = 0; r < depthRows; r++) {
        const u0 = r / depthRows;
        const u1 = (r + 1) / depthRows;
        const um = (u0 + u1) * 0.5;

        const p00 = new THREE.Vector3(x0, yTopAt(u0), zAt(u0));
        const p10 = new THREE.Vector3(x1, yTopAt(u0), zAt(u0));
        const p11 = new THREE.Vector3(x1, yTopAt(u1), zAt(u1));
        const p01 = new THREE.Vector3(x0, yTopAt(u1), zAt(u1));
        const pMid = new THREE.Vector3(xm, yTopAt(um), zAt(um));

        group.add(
          this.createMemberBetween(p00, pMid, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createMemberBetween(p10, pMid, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createMemberBetween(p11, pMid, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createMemberBetween(p01, pMid, diagR, diagR, materials.frameMat, 8)
        );
        group.add(
          this.createNodeHub(pMid, 0.042 * loadScale, materials.stainlessMat)
        );
      }
    }

    // 4. Faceted cambered glass lites (exact 1:1 parity with estimate.glassPanelCount)
    // + tilted 4-point stainless spider fittings at panel corners
    const glassOffset = 0.115;
    const gapX = 0.022;
    const gapU = 0.018;

    for (let i = 0; i < bays; i++) {
      const x0 = -W / 2 + i * bayW + gapX;
      const x1 = -W / 2 + (i + 1) * bayW - gapX;

      for (let r = 0; r < depthRows; r++) {
        const u0 = r / depthRows + gapU;
        const u1 = (r + 1) / depthRows - gapU;

        const g00 = new THREE.Vector3(x0, yTopAt(u0) + glassOffset, zAt(u0));
        const g10 = new THREE.Vector3(x1, yTopAt(u0) + glassOffset, zAt(u0));
        const g11 = new THREE.Vector3(x1, yTopAt(u1) + glassOffset, zAt(u1));
        const g01 = new THREE.Vector3(x0, yTopAt(u1) + glassOffset, zAt(u1));

        group.add(
          this.createQuadGlassPanel(
            g00,
            g01,
            g11,
            g10,
            0.026,
            materials.glassMat,
            "glazing-panel"
          )
        );
      }
    }

    // Tilted spider fittings at interior and edge rib-row intersections
    for (let i = 0; i <= bays; i++) {
      const x = -W / 2 + i * bayW;
      for (let r = 0; r <= depthRows; r++) {
        const u = r / depthRows;
        const du = 0.02;
        const uPrev = Math.max(0, u - du);
        const uNext = Math.min(1, u + du);
        const slope = Math.atan2(
          yTopAt(uNext) - yTopAt(uPrev),
          zAt(uNext) - zAt(uPrev)
        );
        const spider = this.createSpiderFitting(materials.stainlessMat, 0.115);
        spider.position.set(x, yTopAt(u) + glassOffset - 0.028, zAt(u));
        spider.rotation.x = -slope;
        group.add(spider);
      }
    }

    return group;
  }
}
