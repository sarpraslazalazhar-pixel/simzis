<?php

namespace App\Controllers;

use App\Models\AuditEventModel;

class AuditController extends BaseController
{
    public function index(): string
    {
        $action     = trim((string) $this->request->getGet('action'));
        $entityType = trim((string) $this->request->getGet('entity_type'));
        $result     = strtoupper(trim((string) $this->request->getGet('result')));
        $q          = trim((string) $this->request->getGet('q'));

        $model = new AuditEventModel();
        if ($action !== '') {
            $model->like('action', $action);
        }
        if ($entityType !== '') {
            $model->where('entity_type', $entityType);
        }
        if ($result !== '' && in_array($result, ['SUCCESS', 'FAILURE', 'DENIED'], true)) {
            $model->where('result', $result);
        }
        if ($q !== '') {
            $model->groupStart()
                ->like('actor_email', $q)
                ->orLike('reason', $q)
                ->orLike('entity_id', $q)
                ->groupEnd();
        }

        $events = $model->orderBy('occurred_at', 'DESC')->orderBy('id', 'DESC')->paginate(25);

        return $this->renderView('audit/index', [
            'pageTitle'  => 'Jejak Audit',
            'activeMenu' => 'audit',
            'events'     => $events,
            'pager'      => $model->pager,
            'filters'    => [
                'action'      => $action,
                'entity_type' => $entityType,
                'result'      => $result,
                'q'           => $q,
            ],
        ]);
    }
}
