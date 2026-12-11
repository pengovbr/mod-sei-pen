<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * Processo aberto (multiplos orgaos): a sincronizacao e exclusiva do par
 * unidade remetente <-> unidade destinataria.
 *
 * Unidade interna do orgao B para a qual o processo foi repassado nao
 * sincroniza nem devolve; deve devolve-lo a unidade receptora, que entao
 * sincroniza ou devolve.
 */
#[Group('execute_alone_group15')]
class ProcessoAbertoUnidadeInternaDestinoTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $unidadeSecundaria;
    public static $processoTeste;

    /**
     * Unidade secundaria do ORG2. CONTEXTO_ORGAO_B_SIGLA_UNIDADE_SECUNDARIA
     * esta vazia no phpunit.xml.
     */
    private const SIGLA_UNIDADE_SECUNDARIA = 'TESTE_1_1';

    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte.
     * $bolAtivar so vale para quem ORIGINA o envio com processo aberto.
     */
    private function configurarMapeamento(array $arrContrapartida, string $strContexto, bool $bolAtivar): void
    {
        $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
        $this->paginaCadastroMapEnvioCompDigitais->excluirMapeamentosExistentes();

        $this->paginaCadastroMapEnvioCompDigitais->novo();
        $this->paginaCadastroMapEnvioCompDigitais->setarParametros(
            $arrContrapartida['REP_ESTRUTURAS'],
            $arrContrapartida['NOME_UNIDADE']
        );
        $this->paginaCadastroMapEnvioCompDigitais->salvar();
        sleep(1);

        $objBanco = new DatabaseUtils($strContexto);
        $objBanco->execute(
            'update md_pen_envio_comp_digitais set sin_multiplos_orgaos = ? where id_unidade_pen = ?',
            array($bolAtivar ? 'S' : 'N', $arrContrapartida['ID_ESTRUTURA'])
        );

        $arrFlag = $objBanco->query(
            'select sin_multiplos_orgaos from md_pen_envio_comp_digitais where id_unidade_pen = ?',
            array($arrContrapartida['ID_ESTRUTURA'])
        );
        $this->assertNotEmpty(
            $arrFlag,
            'Pre-condicao: Mapeamento de Envio Parcial nao gravado para a estrutura '
                . $arrContrapartida['ID_ESTRUTURA'] . ' no contexto ' . $strContexto . '.'
        );
        $this->assertEquals(
            $bolAtivar ? 'S' : 'N',
            trim((string) $arrFlag[0]['SIN_MULTIPLOS_ORGAOS']),
            'Pre-condicao: a flag de multiplos orgaos nao ficou no estado esperado.'
        );
    }

    private function encerrarSessoes(): void
    {
        foreach (array(CONTEXTO_ORGAO_A_URL, CONTEXTO_ORGAO_B_URL) as $strUrl) {
            try {
                $this->url($strUrl);
                $this->sairSistema();
            } catch (\Exception $e) {
                // ja estava deslogado neste orgao
            }
        }
    }

    private function entrarComo(array $arrOrgao): void
    {
        $this->encerrarSessoes();
        $this->acessarSistema(
            $arrOrgao['URL'],
            $arrOrgao['SIGLA_UNIDADE'],
            $arrOrgao['LOGIN'],
            $arrOrgao['SENHA']
        );
    }

    private function abrirProcessoEAguardarArvore(string $strProtocolo): void
    {
        $this->abrirProcesso($strProtocolo);

        $this->waitUntil(function () {
            try {
                $this->paginaBase->frame(null);
                $this->paginaBase->elByXPath("//iframe[@id='ifrArvore' or @name='ifrArvore']");
                return true;
            } catch (\Exception $e) {
                return null;
            }
        }, PEN_WAIT_TIMEOUT);

        $this->paginaBase->frame(null);
    }

    private function processarPendenciasAte(callable $fnCondicao, int $numCiclosMax = 45): void
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarTramitarPendenciasSimples();

            try {
                if ($fnCondicao()) {
                    return;
                }
            } catch (\Exception $e) {
                // segue para o proximo ciclo
            }

            sleep(3);
        }
    }

    private function incluirDocumentoExterno(array $arrOrgao, string $strContextoBanco, string $strArquivo): void
    {
        putenv('DATABASE_HOST=' . $strContextoBanco);
        $arrDados = $this->gerarDadosDocumentoExternoTeste($arrOrgao, $strArquivo);
        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $this->cadastrarDocumentoExternoFixture($arrDados, $objProtocoloDTO->getDblIdProtocolo());
    }

    private function solicitarSincronizacaoEConfirmar(): void
    {
        $this->paginaProcesso->solicitarSincronizacao('Sincronizar Processo');

        $this->assertStringContainsString(
            'de sincroniza',
            $this->paginaBase->alertTextAndClose(true),
            'A solicitacao de sincronizacao nao foi confirmada.'
        );
    }

    private function contarDocumentosNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from documento
              where id_procedimento = (select id_protocolo from protocolo
                                        where protocolo_formatado = ?)',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function contarDocumentos(array $arrOrgao): int
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $arrDocumentos = $this->paginaProcesso->listarDocumentos();

        return is_array($arrDocumentos) ? count($arrDocumentos) : 0;
    }

    /**
     * Pre: processo aberto no orgao B, tramitado internamente para a unidade
     * secundaria e concluido na unidade receptora.
     */
    public function test_processo_aberto_no_destino_repassado_a_unidade_secundaria()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);
        self::$unidadeSecundaria = self::$destinatario;
        self::$unidadeSecundaria['SIGLA_UNIDADE'] = self::SIGLA_UNIDADE_SECUNDARIA;

        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);

        $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoExternamente(
            self::$processoTeste['PROTOCOLO'],
            self::$destinatario['REP_ESTRUTURAS'],
            self::$destinatario['NOME_UNIDADE'],
            self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
            false,
            null,
            PEN_WAIT_TIMEOUT,
            true,
            true
        );

        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) === 1;
        });

        $this->assertEquals(
            1,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B),
            'Pre-condicao: o destino deveria ter recebido o processo.'
        );

        // Sem manter aberto: o processo e concluido na unidade receptora.
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoInternamente(self::SIGLA_UNIDADE_SECUNDARIA);
    }

    /**
     * Esperado: na secundaria, icones "Sincronizar Processo" e Envio Externo ocultos.
     */
    #[Depends('test_processo_aberto_no_destino_repassado_a_unidade_secundaria')]
    public function test_unidade_secundaria_nao_sincroniza_nem_devolve()
    {
        $this->entrarComo(self::$unidadeSecundaria);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'A unidade secundaria nao deveria exibir o icone Sincronizar Processo.'
        );
        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste('Envio Externo de Processo'),
            'A unidade secundaria nao deveria exibir o icone de Envio Externo.'
        );
    }

    /**
     * Passos: devolver a unidade receptora e sincronizar a partir dela.
     * Esperado: a sincronizacao conclui e a secundaria ve o resultado.
     */
    #[Depends('test_unidade_secundaria_nao_sincroniza_nem_devolve')]
    public function test_receptora_sincroniza_e_secundaria_ve_resultado()
    {
        // Documento novo na origem: e o resultado que a sincronizacao traz.
        $this->incluirDocumentoExterno(self::$remetente, 'org1-database', 'arquivo_pequeno_B.pdf');

        $this->entrarComo(self::$unidadeSecundaria);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoInternamente(self::$destinatario['SIGLA_UNIDADE']);

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->solicitarSincronizacaoEConfirmar();

        putenv('DATABASE_HOST=org1-database');
        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) === 2;
        });

        $this->assertEquals(
            2,
            $this->contarDocumentos(self::$unidadeSecundaria),
            'A unidade secundaria deveria ver o documento trazido pela sincronizacao.'
        );
    }

    public static function tearDownAfterClass(): void
    {
        foreach (array(CONTEXTO_ORGAO_A, CONTEXTO_ORGAO_B) as $strContexto) {
            try {
                $objBanco = new DatabaseUtils($strContexto);
                $objBanco->execute('delete from md_pen_envio_comp_digitais', array());
            } catch (\Exception $e) {
                // ambiente pode nao estar disponivel no encerramento
            }
        }

        parent::tearDownAfterClass();
    }
}
