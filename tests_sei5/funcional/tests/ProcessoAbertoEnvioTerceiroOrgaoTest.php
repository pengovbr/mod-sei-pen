<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-04 (card #1295, origem: issue #1053).
 *
 * Cenario: o orgao A envia um processo no modo aberto para o orgao B. No orgao B,
 * ao abrir o Envio Externo de Processo, o destinatario NAO pode ser escolhido: a
 * tela mostra uma tarja de aviso informando que o destino deve ser o orgao de
 * origem, e os campos Repositorio e Unidade ficam desabilitados e fixos no orgao
 * de origem (A). Logo, nao e possivel enviar o processo para um terceiro orgao.
 *
 * O teste NAO clica em Enviar: nesta tela o envio devolveria o processo ao orgao
 * de origem. A assercao e sobre o que a tela apresenta.
 *
 * Execution Groups
 * #[Group('execute_alone_group15')]
 */
class ProcessoAbertoEnvioTerceiroOrgaoTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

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

    private function configurarMapeamento(array $arrContrapartida, string $strContexto, bool $bolAtivar): void
    {
        $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
        $this->paginaCadastroMapEnvioCompDigitais->excluirMapeamentosExistentes();

        $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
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
    }

    private function contarDocumentos(array $arrOrgao): int
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $arrDocumentos = $this->paginaProcesso->listarDocumentos();

        return is_array($arrDocumentos) ? count($arrDocumentos) : 0;
    }

    /**
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     */
    public function test_enviar_processo_aberto_para_o_destino()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        // Destino mapeia a origem SEM multiplos orgaos; origem mapeia o destino COM multiplos orgaos.
        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);

        $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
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

        $this->assertEquals(
            1,
            $this->contarDocumentos(self::$destinatario),
            'Pre-condicao: o destino deveria ter recebido o documento externo.'
        );
    }

    /**
     * CT-04: no destino, a tela de envio fixa o destinatario no orgao de origem.
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_ct04_destino_nao_consegue_escolher_terceiro_orgao()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);

        // Deixa o driver dentro do iframe do formulario de Envio Externo.
        $this->paginaProcesso->navegarParaTramitarProcesso();

        // O JavaScript da tela desabilita os campos ao carregar a pagina.
        $this->waitUntil(function () {
            try {
                return !$this->paginaTramitar->elById('txtUnidade')->isEnabled();
            } catch (\Exception $e) {
                return false;
            }
        }, PEN_WAIT_TIMEOUT);

        // 1) Tarja de aviso com a orientacao e o nome do orgao de origem.
        $strAviso = $this->paginaTramitar->elByCss('div.infraAreaAviso')->getText();
        $this->assertStringContainsString(
            'Processo compartilhado com m',
            $strAviso,
            'CT-04: a tarja de aviso de processo compartilhado nao foi exibida.'
        );
        $this->assertStringContainsString(
            'que criou o processo.',
            $strAviso,
            'CT-04: a tarja de aviso deveria orientar o envio ao orgao de origem.'
        );
        $this->assertStringContainsString(
            self::$remetente['NOME_UNIDADE'],
            $strAviso,
            'CT-04: a tarja de aviso deveria citar o orgao de origem (A).'
        );

        // 2) Repositorio e Unidade desabilitados.
        $this->assertFalse(
            $this->paginaTramitar->elById('selRepositorioEstruturas')->isEnabled(),
            'CT-04: o campo Repositorio de Estruturas deveria estar desabilitado.'
        );
        $this->assertFalse(
            $this->paginaTramitar->elById('txtUnidade')->isEnabled(),
            'CT-04: o campo Unidade deveria estar desabilitado.'
        );

        // 3) Destino fixo no orgao de origem (A): nao e possivel escolher outro orgao.
        $this->assertEquals(
            (string) self::$remetente['ID_ESTRUTURA'],
            (string) $this->paginaTramitar->elById('hdnIdUnidade')->getAttribute('value'),
            'CT-04: o destino deveria estar fixo no orgao de origem (A).'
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
