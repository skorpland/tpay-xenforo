<?php

namespace tpay\CryptoPayments;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUpgradeTrait;
    use StepRunnerUninstallTrait;

    /*
     * Add providers
     */
    public function installStep1()
    {
        $this->db()->insertBulk('xf_payment_provider', [
            [
                'provider_id' => 'ncp_coinbase_commerce',
                'provider_class' => 'tpay\\CryptoPayments:TPay',
                'addon_id' => 'tpay/CryptoPayments'
            ]
        ], 'provider_id');
    }

    public function uninstallStep1()
    {
        // todo
        $this->db()->delete('xf_payment_provider', 'provider_id IN (?)', implode(',', [
            'ncp_coinbase_commerce'
        ]));
    }
}