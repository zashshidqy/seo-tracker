<?php

namespace App\Enums;

enum GscConnectionStatus: string
{
    case NotConnected = 'not_connected';
    case Connecting = 'connecting';
    case AuthorizationRequired = 'authorization_required';
    case PropertyNotSelected = 'property_not_selected';
    case TestingConnection = 'testing_connection';
    case Connected = 'connected';
    case TokenExpired = 'token_expired';
    case AccessRevoked = 'access_revoked';
    case PermissionInsufficient = 'permission_insufficient';
    case SyncError = 'sync_error';
    case GoogleApiUnavailable = 'google_api_unavailable';

    public function label(): string
    {
        return match ($this) {
            self::NotConnected => 'Not Connected',
            self::Connecting => 'Connecting',
            self::AuthorizationRequired => 'Authorization Required',
            self::PropertyNotSelected => 'Property Not Selected',
            self::TestingConnection => 'Testing Connection',
            self::Connected => 'Connected',
            self::TokenExpired => 'Token Expired',
            self::AccessRevoked => 'Access Revoked',
            self::PermissionInsufficient => 'Permission Insufficient',
            self::SyncError => 'Sync Error',
            self::GoogleApiUnavailable => 'Google API Unavailable',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Connected => 'pass',
            self::Connecting, self::TestingConnection, self::PropertyNotSelected => 'info',
            self::AuthorizationRequired, self::TokenExpired, self::SyncError, self::GoogleApiUnavailable => 'warning',
            self::AccessRevoked, self::PermissionInsufficient => 'fail',
            self::NotConnected => 'neutral',
        };
    }

    public function needsReconnect(): bool
    {
        return in_array($this, [
            self::AuthorizationRequired,
            self::TokenExpired,
            self::AccessRevoked,
        ], true);
    }

    public static function fromRaw(?string $value): self
    {
        if ($value === null || $value === '' || $value === 'disconnected') {
            return self::NotConnected;
        }
        if ($value === 'error') {
            return self::SyncError;
        }

        return self::tryFrom($value) ?? self::NotConnected;
    }
}
