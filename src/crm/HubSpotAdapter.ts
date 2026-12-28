import type { CrmLeadRecord, HubSpotV3Payload } from "../types/parambay";
import {
  getFinishMeta,
  getGlazingMeta,
  getLoadZoneMeta,
  getStructureMeta,
} from "../lib/catalog";
import { CrmAdapter } from "./CrmAdapter";

export class HubSpotAdapter extends CrmAdapter<HubSpotV3Payload> {
  readonly id = "hubspot";
  readonly label = "HubSpot v3";
  readonly shortLabel = "HubSpot";
  readonly endpointPath = "POST /crm/v3/objects/contacts";

  buildPayload(lead: CrmLeadRecord): HubSpotV3Payload {
    const { firstName, lastName } = this.splitName(lead.contact.fullName);
    const structure = getStructureMeta(lead.config.structure);
    const finish = getFinishMeta(lead.config.finish);
    const glazing = getGlazingMeta(lead.config.glazing);
    const loadZone = getLoadZoneMeta(lead.config.loadZone);

    return {
      properties: {
        email: lead.contact.workEmail.trim().toLowerCase(),
        firstname: firstName,
        lastname: lastName,
        company: lead.contact.company.trim(),
        phone: lead.contact.phone.trim(),
        lifecyclestage:
          lead.score.tier === "Hot"
            ? "salesqualifiedlead"
            : "marketingqualifiedlead",
        hs_lead_status: lead.score.tier === "Hot" ? "IN_PROGRESS" : "NEW",
        parambay_lead_id: lead.id,
        parambay_spec_code: lead.estimate.specCode,
        parambay_structure: structure.label,
        parambay_dimensions_ft: `${lead.config.widthFt}W x ${lead.config.depthFt}D x ${lead.config.heightFt}H`,
        parambay_finish: finish.label,
        parambay_glazing: glazing.label,
        parambay_load_zone: loadZone.label,
        parambay_estimate_low_usd: lead.estimate.budgetLowUsd,
        parambay_estimate_high_usd: lead.estimate.budgetHighUsd,
        parambay_lead_score: lead.score.total,
        parambay_lead_tier: lead.score.tier,
        parambay_timeline: lead.contact.timeline,
        utm_source: lead.attribution.source,
        utm_medium: lead.attribution.medium,
        utm_campaign: lead.attribution.campaign,
        gclid: lead.attribution.gclid,
        project_notes: lead.contact.notes.trim(),
      },
    };
  }
}
