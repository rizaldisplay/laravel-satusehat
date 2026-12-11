<?php

namespace App\Services\Bpjs;

use RuntimeException;

/**
 * Penolakan antrean yang wajar (kuota habis, duplikat, dsb). Pesannya
 * dikirim apa adanya ke Mobile JKN / pemanggil API.
 */
class QueueException extends RuntimeException {}
