<?php

use PHPUnit\Framework\Attributes\Depends;

/**
 * CT-21 / issue #1116: processo tramitado como "aberto e sincronizado" nao pode
 * entrar em Bloco de Tramite Externo.
 *
 * Passos do caso de teste: incluir um processo tramitado no modo aberto em um
 * Bloco de Tramite Externo, pela tela do processo e pela tela do bloco.
 *
 * Esperado: a mensagem
 *
 *   "Prezado(a) usuario(a), o processo [no] foi tramitado por meio da
 *    funcionalidade manter aberto e sincronizado. Dessa forma, nao foi possivel
 *    realizar sua insercao no bloco selecionado."
 *
 * e o processo fora do bloco.
 *
 * Os dois caminhos de inclusao nao se comportam igual, e o teste cobre cada um
 * como ele e de fato:
 *
 *   a) TELA DO PROCESSO (arvore; acao pen_incluir_processo_em_bloco_tramite).
 *      PENIntegracao::montarBotaoProcesso() chama
 *      PenBlocoProcessoRN::validarProcessoMultiplosOrgaosParaBloco() ANTES de
 *      montar a barra e, quando o processo e de multiplos orgaos, nem desenha o
 *      botao "Incluir Processo no Bloco de Tramite". O bloqueio e preventivo:
 *      nao ha tela de selecao de bloco e, portanto, nao ha mensagem a conferir
 *      por este caminho. O teste afirma a AUSENCIA do botao e usa um segundo
 *      processo, nunca tramitado, como CONTROLE - sem ele a ausencia passaria
 *      tambem num ambiente onde o botao nunca aparece (sem bloco aberto, sem
 *      unidade mapeada, sem permissao), provando nada.
 *
 *   b) TELA DO BLOCO (Controle de Processos -> "Incluir Processos no Bloco de
 *      Tramite"; acao pen_tramita_em_bloco_adicionar). O botao existe, a tela de
 *      selecao de bloco abre e a validacao roda no POST, em
 *      pen_tramite_processo_em_bloco_cadastrar.php. E por aqui que a mensagem do
 *      caso de teste aparece, e e aqui que se confere que nada foi gravado em
 *      md_pen_bloco_processo.
 *
 * Pre-condicoes montadas pelo proprio teste, sem passar por tela:
 *
 *   - Mapeamento de Envio Parcial dos dois orgaos, cadastrado por fixture no
 *     setUpBeforeClass (e removido no tearDownAfterClass), com a flag
 *     sin_multiplos_orgaos ligada so na ORIGEM - quem origina o envio aberto;
 *     o array EnvioMultiplosOrgaos lista quem RECEBE, entao a unidade de origem
 *     nunca esta nele.
 *   - Bloco de Tramite Externo aberto na unidade da origem.
 *
 * Execution Groups
 * #[Group('execute_alone_group15')]
 */
class TramiteBlocoExternoProcessoAbertoTest extends FixtureCenarioBaseTestCase
{
    /** Atributo alt do botao do modulo na arvore - sem acento no fonte. */
    private const BOTAO_BLOCO = 'Incluir Processo no Bloco de Tramite';

    /** Botao do proprio SEI, usado so para provar que a barra de comandos montou. */
    private const BOTAO_SENTINELA = 'Incluir Documento';

    public static $remetente;
    public static $destinatario;
    public static $processoAberto;
    public static $processoControle;
    public static $objBlocoDeTramiteDTO;
    public static $dblIdProtocoloAberto;

    /** Ids dos Mapeamentos de Envio Parcial criados por este teste, por orgao. */
    public static $arrIdMapeamentoOrgaoA = array();
    public static $arrIdMapeamentoOrgaoB = array();

    /**
     * Cadastra o Mapeamento de Envio Parcial dos dois orgaos ANTES do primeiro
     * teste, direto por fixture.
     *
     * Antes isto era feito dentro do primeiro teste, navegando na tela de
     * Mapeamento de Envio Parcial (dois logins, exclusao dos mapeamentos
     * existentes, cadastro e salvamento). Era caminho de UI ja coberto pelos
     * testes proprios daquela tela, custava dois ciclos de login e falhava por
     * motivo alheio ao CT-21 sempre que a tela mudava.
     *
     * A flag sin_multiplos_orgaos fica ligada so na ORIGEM, que e o estado real
     * de campo: o array EnvioMultiplosOrgaos lista quem RECEBE, entao a unidade
     * de origem nunca esta nele. Ligar os dois lados mascara defeitos.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Destino: mapeamento da origem, SEM a flag.
        self::$arrIdMapeamentoOrgaoB[] = self::cadastrarMapeamentoEnvioParcial(
            CONTEXTO_ORGAO_B,
            'org2-database',
            CONTEXTO_ORGAO_A_ID_REP_ESTRUTURAS,
            CONTEXTO_ORGAO_A_REP_ESTRUTURAS,
            CONTEXTO_ORGAO_A_ID_ESTRUTURA,
            CONTEXTO_ORGAO_A_NOME_UNIDADE,
            'N'
        );

        // Origem: mapeamento do destino, COM a flag - so ela origina o envio aberto.
        self::$arrIdMapeamentoOrgaoA[] = self::cadastrarMapeamentoEnvioParcial(
            CONTEXTO_ORGAO_A,
            'org1-database',
            CONTEXTO_ORGAO_B_ID_REP_ESTRUTURAS,
            CONTEXTO_ORGAO_B_REP_ESTRUTURAS,
            CONTEXTO_ORGAO_B_ID_ESTRUTURA,
            CONTEXTO_ORGAO_B_NOME_UNIDADE,
            'S'
        );

        // Os testes contam com a conexao apontada para a origem (fixtures de
        // processo e documento), igual ao final do setUpBeforeClass da base.
        putenv('DATABASE_HOST=org1-database');
    }

    /**
     * Grava um Mapeamento de Envio Parcial no banco informado e devolve seu id.
     *
     * Limpa antes o mapeamento daquela unidade: PenMapEnvioParcialFixture::cadastrar()
     * DEVOLVE o registro existente sem atualizar sin_multiplos_orgaos, entao uma
     * sobra de outra classe faria o cenario rodar com a flag errada em silencio.
     */
    private static function cadastrarMapeamentoEnvioParcial(
        string $strContexto,
        string $strContextoBanco,
        $numIdEstrutura,
        string $strEstrutura,
        $numIdUnidadePen,
        string $strUnidadePen,
        string $strSinMultiplosOrgaos
    ) {
        putenv('DATABASE_HOST=' . $strContextoBanco);

        $objBanco = new DatabaseUtils($strContexto);
        $objBanco->execute(
            'delete from md_pen_envio_comp_digitais where id_unidade_pen = ?',
            array($numIdUnidadePen)
        );

        $objPenMapEnvioParcialFixture = new \PenMapEnvioParcialFixture();
        $objMapEnvioParcialDTO = $objPenMapEnvioParcialFixture->carregar(array(
            'IdEstrutura' => $numIdEstrutura,
            'StrEstrutura' => $strEstrutura,
            'IdUnidadePen' => $numIdUnidadePen,
            'StrUnidadePen' => $strUnidadePen,
            'SinMultiplosOrgaos' => $strSinMultiplosOrgaos
        ));

        // Conferencia da pre-condicao: sem ela o cenario seguiria como se o
        // mapeamento existisse, e o verde nao provaria que o envio foi mesmo em
        // modo multiplos orgaos.
        $arrFlag = $objBanco->query(
            'select sin_multiplos_orgaos from md_pen_envio_comp_digitais where id_unidade_pen = ?',
            array($numIdUnidadePen)
        );
        self::assertNotEmpty(
            $arrFlag,
            'Pre-condicao: Mapeamento de Envio Parcial nao gravado para a estrutura '
                . $numIdUnidadePen . ' no contexto ' . $strContexto . '.'
        );
        self::assertEquals(
            $strSinMultiplosOrgaos,
            trim((string) $arrFlag[0]['SIN_MULTIPLOS_ORGAOS']),
            'Pre-condicao: a flag de multiplos orgaos nao ficou no estado esperado em ' . $strContexto . '.'
        );

        return $objMapEnvioParcialDTO->getDblId();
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

    /**
     * Abre o processo e so devolve quando a barra de comandos da arvore montou.
     *
     * abrirProcesso() da classe base retorna sem garantir que a tela carregou:
     * tenta pelo Controle de Processos e, se falhar, cai numa busca alternativa,
     * sem conferir o resultado. Perguntar pelo botao do bloco nesse intervalo
     * devolveria "nao existe" por tela nao carregada, e o teste passaria pelo
     * motivo errado. A espera e por CONDICAO: um botao do proprio SEI, que
     * sempre esta na barra de um processo aberto na unidade.
     */
    private function abrirProcessoEAguardarBarraComandos(string $strProtocolo): void
    {
        $this->abrirProcesso($strProtocolo);

        try {
            $this->waitUntil(function () {
                // validarBotaoExiste ja trata a excecao e devolve false; o null
                // mantem o WebDriverWait repetindo em vez de encerrar.
                return $this->paginaProcesso->validarBotaoExiste(self::BOTAO_SENTINELA) ? true : null;
            }, PEN_WAIT_TIMEOUT);
        } catch (\Exception $e) {
            throw new \Exception(
                'A barra de comandos do processo ' . $strProtocolo . ' nao montou.',
                0,
                $e
            );
        }
    }

    /**
     * Conta os tramites registrados para o processo na origem.
     * Serve de pre-condicao: a validacao do #1116 parte do ULTIMO tramite
     * (ProcessoEletronicoRN::validarProcessoBlocoMultiplosOrgaos), entao sem
     * tramite gravado nao ha o que validar e o teste nao provaria nada.
     */
    private function contarTramitesNaOrigem(): int
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arrResultado = $objBanco->query(
            'select count(*) as total
               from md_pen_tramite t
               join md_pen_processo_eletronico p on p.numero_registro = t.numero_registro
              where p.id_procedimento = ?',
            array(self::$dblIdProtocoloAberto)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Quantas vezes o processo aberto consta no bloco criado por este teste.
     * A conferencia vai ao banco, e nao a tela do bloco: a pagina de blocos
     * lista todos os blocos da unidade e os helpers existentes clicam no
     * primeiro deles, que nao e necessariamente o nosso.
     */
    private function contarProcessoNoBloco(): int
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arrResultado = $objBanco->query(
            'select count(*) as total from md_pen_bloco_processo where id_protocolo = ? and id_bloco = ?',
            array(self::$dblIdProtocoloAberto, self::$objBlocoDeTramiteDTO->getNumId())
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Espera a tela "Incluir Processo(s) no Bloco de Tramite" montar.
     *
     * A comparacao usa so o trecho sem acento do titulo: o fonte do modulo e
     * ISO-8859-1 e o texto chega do navegador em UTF-8, e uma divergencia de
     * codificacao faria o teste falhar por motivo alheio ao #1116.
     */
    private function aguardarTelaDeSelecaoDeBloco(): void
    {
        try {
            $this->waitUntil(function () {
                return strpos($this->tituloDaTela(), 'Incluir Processo(s) no Bloco de Tr') !== false
                    ? true
                    : null;
            }, 30);
        } catch (\Exception $e) {
            throw new \Exception(
                'Pre-condicao: a tela de selecao de bloco nao abriu. ' . $this->diagnosticarTela(),
                0,
                $e
            );
        }
    }

    /**
     * Texto do <h1> da barra de localizacao - onde o SEI escreve o titulo da tela
     * (InfraPaginaEsquema3::montarBarraLocalizacao).
     */
    private function tituloDaTela(): string
    {
        try {
            $this->paginaBase->frame(null);
            return $this->paginaBase->elByXPath("//div[@id='divInfraBarraLocalizacao']//h1")->getText();
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Estado da tela para diagnostico quando uma espera esgota. Cada leitura vai
     * em try/catch proprio: uma falha aqui nao pode mascarar o erro original.
     */
    private function diagnosticarTela(): string
    {
        $arrInfo = array();

        try {
            $arrInfo[] = 'url=' . self::$driver->getCurrentURL();
        } catch (\Exception $e) {
            $arrInfo[] = 'url=<indisponivel>';
        }

        try {
            $arrInfo[] = 'h1="' . $this->tituloDaTela() . '"';
        } catch (\Exception $e) {
            $arrInfo[] = 'h1=<indisponivel>';
        }

        try {
            $strTexto = preg_replace('/\s+/', ' ', $this->paginaBase->getConteudoBody());
            $arrInfo[] = 'corpo="' . substr($strTexto, 0, 300) . '"';
        } catch (\Exception $e) {
            $arrInfo[] = 'corpo=<indisponivel>';
        }

        return implode(' | ', $arrInfo);
    }

    /**
     * Mensagem esperada, exatamente como PenBlocoProcessoRN::validarProcessoMultiplosOrgaosParaBloco()
     * a monta. O fonte do modulo e ISO-8859-1 e o texto lido da tela pelo
     * Selenium vem em UTF-8, dai a conversao.
     */
    private function mensagemEsperada(string $strProtocolo): string
    {
        return mb_convert_encoding(
            'Prezado(a) usuário(a), o processo ' . $strProtocolo
                . ' foi tramitado por meio da funcionalidade manter aberto e sincronizado.'
                . ' Dessa forma, não foi possível realizar sua inserção no bloco selecionado.',
            'UTF-8',
            'ISO-8859-1'
        );
    }

    /**
     * Pre-condicao de todo o cenario: processo tramitado da ORG1 para a ORG2
     * mantendo-o aberto e sincronizado, mais um processo de controle e o bloco
     * de tramite aberto na unidade.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * Mantido como comentario, seguindo a convencao da suite: como atributo real
     * o PHPUnit aborta com "depends on ... which does not exist", porque
     * setUpBeforeClass nao e um metodo de teste.
     */
    public function test_tramitar_processo_mantendo_aberto()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        // O Mapeamento de Envio Parcial dos dois orgaos ja vem do setUpBeforeClass.
        $this->entrarComo(self::$remetente);

        // Bloco de Tramite Externo aberto na unidade da origem (estado 'A').
        $objBlocoDeTramiteFixture = new \BlocoDeTramiteFixture();
        self::$objBlocoDeTramiteDTO = $objBlocoDeTramiteFixture->carregar(array(
            'IdUnidade' => 110000001,
            'Descricao' => 'Bloco CT-21 processo aberto'
        ));

        // Processo de controle: nunca tramitado, portanto elegivel ao bloco.
        // E ele que prova, no teste seguinte, que o botao aparece quando deve.
        self::$processoControle = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloControleDTO = $this->cadastrarProcessoFixture(self::$processoControle);
        $this->cadastrarDocumentoExternoFixture(
            $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_B.pdf'),
            $objProtocoloControleDTO->getDblIdProtocolo()
        );

        // Processo do cenario.
        self::$processoAberto = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoAberto);
        self::$dblIdProtocoloAberto = $objProtocoloDTO->getDblIdProtocolo();
        $this->cadastrarDocumentoExternoFixture(
            $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf'),
            $objProtocoloDTO->getDblIdProtocolo()
        );

        $this->abrirProcesso(self::$processoAberto['PROTOCOLO']);
        $this->tramitarProcessoExternamente(
            self::$processoAberto['PROTOCOLO'],
            self::$destinatario['REP_ESTRUTURAS'],
            self::$destinatario['NOME_UNIDADE'],
            self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
            false,
            null,
            PEN_WAIT_TIMEOUT,
            true,
            true
        );

        $this->assertGreaterThan(
            0,
            $this->contarTramitesNaOrigem(),
            'Pre-condicao: nenhum tramite registrado na origem - o envio em modo aberto nao aconteceu.'
        );

        // Manter aberto e sincronizado: o processo continua aberto na origem.
        // Se tivesse fechado, a ausencia do botao no teste seguinte se explicaria
        // pelo processo fechado, e nao pela regra do #1116.
        $this->abrirProcessoEAguardarBarraComandos(self::$processoAberto['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->processoAberto(),
            'Pre-condicao: o processo deveria seguir aberto na unidade de origem.'
        );
    }

    /**
     * Caminho (a): na tela do processo o modulo nem oferece a inclusao em bloco.
     */
    #[Depends('test_tramitar_processo_mantendo_aberto')]
    public function test_tela_do_processo_nao_oferece_inclusao_em_bloco()
    {
        putenv('DATABASE_HOST=org1-database');
        $this->entrarComo(self::$remetente);

        // Controle: processo comum, mesma unidade, mesma sessao, mesmo bloco
        // aberto. Se o botao nao aparecer aqui, a ausencia no outro processo
        // nao tem valor nenhum e o teste precisa falhar dizendo isso.
        $this->abrirProcessoEAguardarBarraComandos(self::$processoControle['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste(self::BOTAO_BLOCO),
            'Pre-condicao: o botao "' . self::BOTAO_BLOCO . '" deveria aparecer para um processo'
                . ' comum. Sem isso, a ausencia dele no processo aberto nao prova o bloqueio do #1116.'
        );

        // Cenario: processo tramitado em modo aberto e sincronizado.
        $this->abrirProcessoEAguardarBarraComandos(self::$processoAberto['PROTOCOLO']);
        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste(self::BOTAO_BLOCO),
            'CT-21: a tela do processo nao deveria oferecer a inclusao em bloco para processo'
                . ' tramitado por meio da funcionalidade manter aberto e sincronizado.'
        );

        $this->assertEquals(
            0,
            $this->contarProcessoNoBloco(),
            'CT-21: o processo aberto nao deveria constar em nenhum bloco.'
        );
    }

    /**
     * Caminho (b): pela tela do bloco a inclusao e recusada com a mensagem do
     * caso de teste, e o processo fica fora do bloco.
     */
    #[Depends('test_tramitar_processo_mantendo_aberto')]
    public function test_tela_do_bloco_recusa_processo_aberto()
    {
        putenv('DATABASE_HOST=org1-database');
        $this->entrarComo(self::$remetente);

        $strProtocolo = self::$processoAberto['PROTOCOLO'];

        $this->paginaBase->navegarParaControleProcesso();
        $this->paginaTramiteEmBloco->selecionarProcesso($strProtocolo);
        $this->paginaTramiteEmBloco->selecionarTramiteEmBloco();

        $this->aguardarTelaDeSelecaoDeBloco();

        $this->paginaTramiteEmBloco->selecionarBloco(self::$objBlocoDeTramiteDTO->getNumId());
        $this->paginaTramiteEmBloco->clicarSalvar();
        sleep(1);

        $strMensagem = $this->paginaTramiteEmBloco->buscarMensagemAlerta();

        $this->assertStringContainsString(
            $this->mensagemEsperada($strProtocolo),
            $strMensagem,
            'CT-21: a mensagem de recusa da inclusao em bloco nao foi exibida.'
        );

        $this->assertEquals(
            0,
            $this->contarProcessoNoBloco(),
            'CT-21: apesar da mensagem, o processo foi gravado no bloco.'
        );

        $this->sairSistema();
    }

    /**
     * Remove os Mapeamentos de Envio Parcial criados no setUpBeforeClass.
     *
     * Obrigatorio: a flag sin_multiplos_orgaos sobrevive a classe e faria os
     * testes seguintes tramitarem em modo multiplos orgaos sem pedir. Roda ANTES
     * de parent::tearDownAfterClass(), que encerra o driver.
     */
    public static function tearDownAfterClass(): void
    {
        $arrLimpeza = array(
            'org2-database' => self::$arrIdMapeamentoOrgaoB,
            'org1-database' => self::$arrIdMapeamentoOrgaoA
        );

        foreach ($arrLimpeza as $strContextoBanco => $arrIdMapeamento) {
            putenv('DATABASE_HOST=' . $strContextoBanco);

            foreach ($arrIdMapeamento as $dblIdMapeamento) {
                try {
                    $objPenMapEnvioParcialFixture = new \PenMapEnvioParcialFixture();
                    $objPenMapEnvioParcialFixture->remover(array('Id' => $dblIdMapeamento));
                } catch (\Exception $e) {
                    // ambiente pode nao estar disponivel no encerramento
                }
            }
        }

        self::$arrIdMapeamentoOrgaoA = array();
        self::$arrIdMapeamentoOrgaoB = array();

        putenv('DATABASE_HOST=org1-database');

        parent::tearDownAfterClass();
    }
}
