<?php
declare(strict_types=1);

namespace App\controller\admin;

use App\model\ReviewAppsData;
use App\controller\BaseController;
use Src\Update;
use Src\functionality\SendEmailFunctionality;
use Src\DeleteFn;

final class ReviewApps extends ReviewAppsData
{
    private $id;
    private const REDIRECT = "/admin/reviewApps";

    public function __construct()
    {
        \App\middleware\SuperAdminGuard::assertSuperAdmin();
    }

    // get the new application page 
    public function get(): void
    {
        $result = $this->index();
        BaseController::viewWithCsp('admin/reviewApps', ['result' => $result, 'no' => 1]);
    }

    // once the POST action is submitted, use this to get the customer's data and set customer's id
    private function getCustomerData() : array
    {
        $rawId = $_POST['id'] ?? '';
        $id = is_string($rawId) ? checkInput($rawId) : '';
        $this->id = is_string($id) ? $id : '';
        if ($this->id === '') {
            throw new \Src\Exceptions\ValidationException('Application ID is required.');
        }

        $data = $this->getWithId($this->id);
        $data2 = null;
        if (is_array($data)) {
            foreach ($data as $data2);
        }

        if (!is_array($data2) || empty($data2['id'])) {
            throw new \Src\Exceptions\NotFoundException('Application not found.');
        }

        return $data2;
    }

    // // update the account status in the decision table 
    private function updateAccountStatus(string $acctStatus): void
    {
        $accountUpdate = new Update('account');
        $accountUpdate->updateTable(column: 'status', columnAnswer: $acctStatus, identifier: 'id', identifierAnswer: $this->id);

    //    return $checkUpdateStatus ??= throw new Exception("Error Processing Request - account status");
    }

    public function approve(): void
    {
        try {
            \Src\CheckToken::tokenCheck();
            $data = $this->getCustomerData();
            if (!\App\classes\Pusher::outboundBlocked()) {
                SendEmailFunctionality::email("msg/admin/approve",  "Membership Approval for {$data['firstName']}", $data, 'member');
            }

            $this->updateAccountStatus('approved');
            redirect(self::REDIRECT);
            exit;
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    public function cancel(): void
    {
        try {
            \Src\CheckToken::tokenCheck();
            $data = $this->getCustomerData();
            if (!\App\classes\Pusher::outboundBlocked()) {
                SendEmailFunctionality::email("msg/admin/cancel", "FamilyPlatform membership application cancellation", $data, 'member');
            }
            $this->updateAccountStatus('cancel');

            DeleteFn::deleteOneRow("contact", "id", $data['id']);

            redirect(self::REDIRECT);

        } catch (\Throwable $th) {
            showError($th);
        }
    }

    public function delete(): void
    {
        try {
            \Src\CheckToken::tokenCheck();

            $data = $this->getCustomerData();
      
            $data['email'] = 'application@loaneasyfinance.com';
            if (!\App\classes\Pusher::outboundBlocked()) {
                SendEmailFunctionality::email("msg/admin/delete", "Delete App", $data, "admin");
            }
            $this->updateAccountStatus('deleted');

            DeleteFn::deleteOneRow("contact", "id", $data['id']);

            redirect(self::REDIRECT);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    public function decline(): void
    {
        try {
            \Src\CheckToken::tokenCheck();
            $data = $this->getCustomerData();
            if (!\App\classes\Pusher::outboundBlocked()) {
                SendEmailFunctionality::email("msg/admin/decline",  "Decision", $data, 'member');
            }
            $this->updateAccountStatus('declined');
            redirect(self::REDIRECT);
        } catch (\Throwable $th) {
            showError($th);
        }
    }
}
