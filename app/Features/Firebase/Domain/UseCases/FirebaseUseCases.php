<?php

namespace App\Features\Firebase\Domain\UseCases;

use App\Features\Firebase\Data\Models\FcmToken;
use App\Features\Firebase\Domain\Exceptions\FirebaseCredentialsMissing;
use Kreait\Firebase\Auth;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging;

class FirebaseUseCases
{
    protected $factory;

    protected Auth $auth;

    protected Messaging $messaging;

    public function __construct()
    {
        $credentialsPath = config('services.firebase.credentials');
        if (! $credentialsPath || ! file_exists($credentialsPath)) {
            throw new FirebaseCredentialsMissing("Firebase credentials file missing at: {$credentialsPath}");
        }
        $this->factory = (new Factory)->withServiceAccount($credentialsPath);
        $this->auth = $this->factory->createAuth();
        $this->messaging = $this->factory->createMessaging();
    }

    public function getAuth()
    {
        return $this->auth;
    }

    public function getMessaging(): Messaging
    {
        return $this->messaging;
    }

    public function findUserByUID(string $uid)
    {
        try {
            return $this->auth->getUser($uid);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function verify(string $idToken): Token
    {
        return $this->auth->verifyIdToken($idToken);
    }

    public function getUidFromIdToken(string $idToken): string
    {
        $verifiedToken = $this->auth->verifyIdToken($idToken);

        return $verifiedToken->claims()->get('sub');
    }

    public function verifiedIdToken($request)
    {
        $id_token = $request->input('id_token') ?? $request->input('idToken');
        $verifiedIdToken = $this->auth->verifyIdToken(
            $id_token,
        );
        $firebaseUid = $verifiedIdToken->claims()->get('sub');

        return $firebaseUid;
    }

    public function upsertFcm(
        $request,
        $userId,
    ): array {
        $token = $request->input('fcm_token') ?? $request->input('fcmToken');

        if (! is_string($token) || $token === '') {
            return [];
        }

        try {
            FcmToken::where('fcm_token', $token)->delete();
            FcmToken::create([
                'user_id' => $userId,
                'fcm_token' => $token,
                'device_type' => $request->input('device.device_type', 'unknown'),
            ]);
            $this->subscribeTokenToTopic($token, 'all');
        } catch (\Throwable $fcmEx) {
            report($fcmEx);
        }

        return [];
    }

    public function subscribeTokenToTopic(string $fcmToken, string $topicName)
    {
        try {
            $messaging = $this->getMessaging();
            $messaging->subscribeToTopic($topicName, $fcmToken);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
