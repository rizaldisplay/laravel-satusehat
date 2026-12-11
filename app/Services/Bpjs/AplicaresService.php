<?php

namespace App\Services\Bpjs;

/**
 * Aplicares: informasi ketersediaan tempat tidur.
 */
class AplicaresService
{
    public function __construct(public readonly BpjsClient $client, protected ?string $kodePpk) {}

    protected function ppk(): string
    {
        return $this->kodePpk ?: throw new BpjsException('BPJS_KODE_PPK belum diisi.', service: 'aplicares');
    }

    public function refKelas(): BpjsResponse
    {
        return $this->client->get('rest/ref/kelas');
    }

    public function read(int $start = 1, int $limit = 100): BpjsResponse
    {
        return $this->client->get("rest/bed/read/{$this->ppk()}/{$start}/{$limit}");
    }

    /**
     * @param  array  $bed  kodekelas, koderuang, namaruang, kapasitas, tersedia,
     *                      tersediapria, tersediawanita, tersediapriawanita
     */
    public function create(array $bed): BpjsResponse
    {
        return $this->client->post("rest/bed/create/{$this->ppk()}", $bed);
    }

    public function update(array $bed): BpjsResponse
    {
        return $this->client->post("rest/bed/update/{$this->ppk()}", $bed);
    }

    public function delete(string $kodeKelas, string $kodeRuang): BpjsResponse
    {
        return $this->client->post("rest/bed/delete/{$this->ppk()}", ['kodekelas' => $kodeKelas, 'koderuang' => $kodeRuang]);
    }
}
