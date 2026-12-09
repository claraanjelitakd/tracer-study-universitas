<?php

namespace App\Services\LinkedIn\Exceptions;

use Exception;

/**
 * Exception yang dilempar ketika profil LinkedIn tidak ditemukan di sistem penyedia.
 * Mensimulasikan status HTTP 404 / PROFILE_NOT_FOUND.
 */
class LinkedInProfileNotFoundException extends Exception
{
    /**
     * Membuat instance exception ketika profil LinkedIn untuk username terkait tidak ditemukan.
     *
     * @param  string  $username  Username LinkedIn yang dicari.
     * @param  int  $code  Kode status error (default 404).
     * @param  Exception|null  $previous  Exception sebelumnya jika ada.
     */
    public function __construct(string $username, int $code = 404, ?Exception $previous = null)
    {
        parent::__construct("Profil LinkedIn untuk pengguna '{$username}' tidak ditemukan.", $code, $previous);
    }
}
