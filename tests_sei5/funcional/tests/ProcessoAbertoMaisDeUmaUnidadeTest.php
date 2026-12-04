<?php

use PHPUnit\Framework\Attributes\{Group,Large};

/**
 * Processo aberto em mais de uma unidade nao pode ser sincronizado nem devolvido.
 *
 * ORG2 (B) cria o processo e envia para ORG1 (A) mantendo-o aberto na origem.
 * ORG1 recebe e tramita internamente para a unidade secundaria mantendo-o aberto
 * na atual. Com duas unidades abertas, A nao pode sincronizar nem devolver.
 *
 * #[Group('execute_alone_group9')]
 */
#[Large]
#[Group('execute_alone_group9')]
class ProcessoAbertoMaisDeUmaUnidadeTest extends FixtureCenarioBaseTestCase
{
  public static $remetente;
  public static $destinatario;
  public static $processoTeste;
  public static $objProtocoloDTO;

  /**
   * Processo aberto em A e B: ORG2 envia, ORG1 tramita internamente mantendo aberto,
   * e as acoes de sincronizacao e devolucao em A sao bloqueadas sem criar tramite.
   */
  public function test_processo_aberto_em_mais_de_uma_unidade_bloqueia_sincronizacao_e_devolucao()
  {
    // B é a origem (remetente); A e o destino (destinatario).
    self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_B);
    self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_A);

    // Encerra as sessoes nos dois orgaos e entra como a unidade informada.
    $entrarComo = function (array $arrOrgao) {
      foreach (array(CONTEXTO_ORGAO_A_URL, CONTEXTO_ORGAO_B_URL) as $strUrl) {
        try {
          $this->url($strUrl);
          $this->sairSistema();
        } catch (\Exception $e) {
          // ja estava deslogado neste orgao
        }
      }
      $this->acessarSistema($arrOrgao['URL'], $arrOrgao['SIGLA_UNIDADE'], $arrOrgao['LOGIN'], $arrOrgao['SENHA']);
    };

    // Abre o processo e so segue quando a arvore estiver montada.
    $abrirProcessoEAguardarArvore = function (string $strProtocolo) {
      $arvoreMontada = function () {
        try {
          $this->paginaBase->frame(null);
          $this->paginaBase->elByXPath("//iframe[@id='ifrArvore' or @name='ifrArvore']");
          return true;
        } catch (\Exception $e) {
          return false;
        }
      };

      $this->abrirProcesso($strProtocolo);

      // Se a busca nao abriu o processo, recarrega e tenta pelo link da lista.
      if (!$arvoreMontada()) {
        $this->paginaBase->refresh();
        $this->paginaBase->navegarParaControleProcesso();
        $this->paginaControleProcesso->abrirProcesso($strProtocolo);
      }

      try {
        $this->waitUntil($arvoreMontada, PEN_WAIT_TIMEOUT);
      } catch (\Exception $e) {
        $this->paginaBase->frame(null);
        throw new \Exception(
          'Arvore nao montou apos abrir ' . $strProtocolo . '. URL: ' . self::$driver->getCurrentURL(),
          0,
          $e
        );
      }

      $this->paginaBase->frame(null);
    };

    // Conta os protocolos e os tramites do processo no banco do contexto informado.
    $contarProtocolo = function (string $strContexto) {
      $objBanco = new DatabaseUtils($strContexto);
      $arrResultado = $objBanco->query(
        'select count(*) as total from protocolo where protocolo_formatado = ?',
        array(self::$processoTeste['PROTOCOLO'])
      );
      return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    };

    $contarTramites = function (string $strContexto) {
      $objBanco = new DatabaseUtils($strContexto);
      $arrResultado = $objBanco->query(
        'select count(*) as total from md_pen_tramite tra
           inner join md_pen_processo_eletronico pen on pen.numero_registro = tra.numero_registro
           inner join protocolo p on p.id_protocolo = pen.id_procedimento
          where p.protocolo_formatado = ?',
        array(self::$processoTeste['PROTOCOLO'])
      );
      return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    };

    // Mapeamento de envio parcial: A recebe B sem a flag; B recebe A com a flag.
    $arrMapeamentos = array(
      array('sessao' => self::$destinatario, 'contrapartida' => self::$remetente, 'contexto' => CONTEXTO_ORGAO_A, 'flag' => 'N'),
      array('sessao' => self::$remetente, 'contrapartida' => self::$destinatario, 'contexto' => CONTEXTO_ORGAO_B, 'flag' => 'S'),
    );
    foreach ($arrMapeamentos as $arrMapa) {
      $entrarComo($arrMapa['sessao']);

      // Remove os mapeamentos existentes e cria o novo para a contrapartida.
      $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
      $this->paginaCadastroMapEnvioCompDigitais->excluirMapeamentosExistentes();
      $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
      $this->paginaCadastroMapEnvioCompDigitais->novo();
      $this->paginaCadastroMapEnvioCompDigitais->setarParametros(
        $arrMapa['contrapartida']['REP_ESTRUTURAS'],
        $arrMapa['contrapartida']['NOME_UNIDADE']
      );
      $this->paginaCadastroMapEnvioCompDigitais->salvar();
      sleep(1);

      // A flag so vale para quem origina o envio com processo aberto (B).
      $objBanco = new DatabaseUtils($arrMapa['contexto']);
      $objBanco->execute(
        'update md_pen_envio_comp_digitais set sin_multiplos_orgaos = ? where id_unidade_pen = ?',
        array($arrMapa['flag'], $arrMapa['contrapartida']['ID_ESTRUTURA'])
      );
    }

    // Fixtures gravam no banco definido por DATABASE_HOST: o processo deve nascer no ORG2 (B).
    putenv('DATABASE_HOST=org2-database');

    // Cria o processo e um documento interno assinado na origem (B).
    self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
    self::$objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);
    $documentoTeste = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
    $this->cadastrarDocumentoInternoFixture($documentoTeste, self::$objProtocoloDTO->getDblIdProtocolo());

    // Restaura o banco padrao (ORG1) para as acoes seguintes.
    putenv('DATABASE_HOST=org1-database');

    // B envia o processo para A mantendo-o aberto na origem.
    $entrarComo(self::$remetente);
    $abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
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

    // Processa as pendencias de tramite ate o processo chegar em A.
    for ($i = 0; $i < 45 && $contarProtocolo(CONTEXTO_ORGAO_A) !== 1; $i++) {
      $this->executarTramitarPendenciasSimples();
      sleep(3);
    }

    // A tramita internamente para a unidade secundaria, mantendo aberto na atual.
    $entrarComo(self::$destinatario);
    $abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
    $this->tramitarProcessoInternamente(self::$destinatario['SIGLA_UNIDADE_SECUNDARIA'], true);

    // Guarda a quantidade de tramites para comparar apos as acoes bloqueadas.
    $numTramitesAntes = $contarTramites(CONTEXTO_ORGAO_A);

    // (a) A tenta sincronizar: deve ser bloqueado com alerta e sem criar tramite.
    $entrarComo(self::$destinatario);
    $abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
    $this->paginaProcesso->solicitarSincronizacao('Sincronizar Processo');
    $strAlertaSincronizacao = $this->paginaBase->alertTextAndClose(true);

    $this->assertStringContainsString(
      'mais de uma unidade',
      $strAlertaSincronizacao,
      'Sincronizacao deveria ser bloqueada com processo aberto em mais de uma unidade.'
    );
    $this->assertStringContainsString(self::$destinatario['SIGLA_UNIDADE'], $strAlertaSincronizacao);
    $this->assertStringContainsString(self::$destinatario['SIGLA_UNIDADE_SECUNDARIA'], $strAlertaSincronizacao);
    $this->assertEquals(
      $numTramitesAntes,
      $contarTramites(CONTEXTO_ORGAO_A),
      'A sincronizacao bloqueada nao deveria criar tramite.'
    );

    // (b) A tenta devolver: deve ser bloqueado com excecao e sem criar tramite.
    $entrarComo(self::$destinatario);
    $abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

    $strErroDevolucao = null;
    try {
      $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(false);
    } catch (\Exception $e) {
      $strErroDevolucao = $e->getMessage();
    }

    $this->assertNotNull(
      $strErroDevolucao,
      'A devolucao deveria ser bloqueada com processo aberto em mais de uma unidade.'
    );
    $this->assertStringContainsString('mais de uma unidade', $strErroDevolucao);
    $this->assertStringContainsString(self::$destinatario['SIGLA_UNIDADE'], $strErroDevolucao);
    $this->assertStringContainsString(self::$destinatario['SIGLA_UNIDADE_SECUNDARIA'], $strErroDevolucao);
    $this->assertEquals(
      $numTramitesAntes,
      $contarTramites(CONTEXTO_ORGAO_A),
      'A devolucao bloqueada nao deveria criar tramite.'
    );

    
  }
}