<?php
declare(strict_types=1);

namespace App;

use App\Repo\Forms;
use App\Repo\Submissions;

/** Envia (o reenvia) un enviament desat a Odoo i n'actualitza l'estat. */
final class LeadService
{
    /** @return array{ok: bool, lead_id: ?int, error: ?string} */
    public static function send(int $submissionId): array
    {
        $submission = Submissions::find($submissionId);
        if ($submission === null) {
            return ['ok' => false, 'lead_id' => null, 'error' => 'Enviament inexistent'];
        }
        $form = Forms::find((int) $submission['form_id']);
        if ($form === null) {
            return ['ok' => false, 'lead_id' => null, 'error' => 'Formulari inexistent'];
        }

        $env = OdooClient::envName();
        try {
            $client = OdooClient::fromEnv();
            $vals = LeadMapper::build($form, $submission['data'], $submission['meta']);
            $leadId = $client->create('crm.lead', $vals);
            Submissions::markSent($submissionId, $env, $leadId);
            return ['ok' => true, 'lead_id' => $leadId, 'error' => null];
        } catch (\Throwable $e) {
            error_log("[odoo] enviament $submissionId: " . $e->getMessage());
            Submissions::markError($submissionId, $env, $e->getMessage());
            return ['ok' => false, 'lead_id' => null, 'error' => $e->getMessage()];
        }
    }
}
