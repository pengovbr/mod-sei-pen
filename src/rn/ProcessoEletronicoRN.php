<?php

$dirSeiVendor = !defined("DIR_SEI_VENDOR") ? getenv("DIR_SEI_VENDOR") ?:  __DIR__ . "/../vendor" : DIR_SEI_VENDOR;
require_once $dirSeiVendor . '/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Handler\CurlHandler;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Solarium\Client as SolrClient;

class ProcessoNaoPodeSerDesbloqueadoException extends Exception
{
}

/**
 * Classe representando a interface de comunicação com os serviços do Barramento do PEN
 */
class ProcessoEletronicoRN extends InfraRN
{
    /* TAREFAS DE EXPEDIÇÃO DE PROCESSOS */
    //Está definindo o comportamento para a tarefa $TI_PROCESSO_EM_PROCESSAMENTO
  public static $TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO = 'PEN_PROCESSO_EXPEDIDO';
  public static $TI_PROCESSO_ELETRONICO_PROCESSO_RECEBIDO = 'PEN_PROCESSO_RECEBIDO';
  public static $TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_CANCELADO = 'PEN_PROCESSO_CANCELADO';
  public static $TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_RECUSADO = 'PEN_PROCESSO_RECUSADO';
  public static $TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_EXTERNO = 'PEN_OPERACAO_EXTERNA';
  public static $TI_PROCESSO_ELETRONICO_PROCESSO_ABORTADO = 'PEN_EXPEDICAO_PROCESSO_ABORTADA';
  public static $TI_DOCUMENTO_AVULSO_RECEBIDO = 'PEN_DOCUMENTO_AVULSO_RECEBIDO';
  public static $TI_PROCESSO_ELETRONICO_REPRODUCAO_ULTIMO_TRAMITE_EXPEDIDO = 'PEN_REPRODUCAO_ULTIMO_TRAMITE_EXPEDIDO';
  public static $TI_PROCESSO_ELETRONICO_REPRODUCAO_ULTIMO_TRAMITE_RECEBIDO = 'PEN_REPRODUCAO_ULTIMO_TRAMITE_RECEBIDO';
  public static $TI_PROCESSO_ELETRONICO_REPRODUCAO_ULTIMO_TRAMITE_FINALIZADO = 'PEN_REPRODUCAO_ULTIMO_TRAMITE_FINALIZADO';
  

  public static $TI_PROCESSO_ELETRONICO_ENVIO_MULTIPLOS_ORGAOS = 'PEN_ENVIO_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_RECEBIMENTO_MULTIPLOS_ORGAOS = 'PEN_RECEBIMENTO_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS = 'PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS = 'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS_CONCLUIR = 'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_CONCLUIR';

  public static $TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO';
  public static $TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_ORIGEM = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_ORIGEM';
  public static $TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_RECUSA = 'PEN_SINC_MULTIPLOS_ORGAOS_RECUSA';
  public static $TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_NAO_ASSINADO = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_NAO_ASSINADO';
  public static $TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_AUTO = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_AUTO';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO = 'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO';
  
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO = 'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_ENVIO_MULTIPLOS_ORGAOS = 'PEN_PEDIDO_ENVIO_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS = 'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS_CONCLUIR = 'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS_CONCLUIR';
  public static $TI_PROCESSO_ELETRONICO_AUTO_ENVIO_MULTIPLOS_ORGAOS = 'PEN_PROCESSO_AUTO_ENVIO_MULTIPLOS_ORGAOS';
  public static $TI_PROCESSO_ELETRONICO_ENVIO_MULTIPLOS_ORGAOS_REMETENTE = 'PEN_ENVIO_MULTIPLOS_ORGAOS_REMETENTE';
  public static $TI_PROCESSO_ELETRONICO_REORDENACAO_AUTOMATICA_PROCESSO = 'PEN_REORDENACAO_AUTOMATICA_PROCESSO';

    /* TIPO DE PROTOCOLO RECEBIDO PELO BARRAMENTO - SE PROCESSO OU DOCUMENTO AVULSO */
  public static $STA_TIPO_PROTOCOLO_PROCESSO = 'P';
  public static $STA_TIPO_PROTOCOLO_DOCUMENTO_AVULSO = 'D';

    /* NÍVEL DE SIGILO DE PROCESSOS E DOCUMENTOS */
  public static $STA_SIGILO_PUBLICO = '1';
  public static $STA_SIGILO_RESTRITO = '2';
  public static $STA_SIGILO_SIGILOSO = '3';

    /* RELAÇÃO DE SITUAÇÕES POSSÍVEIS EM UM TRÂMITE */
  public static $STA_SITUACAO_TRAMITE_SOLICITACAO_PENDENCIA = 0;
  public static $STA_SITUACAO_TRAMITE_NAO_INICIADO = 0;                       // Não Iniciado - Aguardando envio de Metadados pela solução
  public static $STA_SITUACAO_TRAMITE_INICIADO = 1;                           // Iniciado - Metadados recebidos pela solução
  public static $STA_SITUACAO_TRAMITE_COMPONENTES_ENVIADOS_REMETENTE = 2;     // Componentes digitais recebidos pela solução
  public static $STA_SITUACAO_TRAMITE_METADADOS_RECEBIDO_DESTINATARIO = 3;    // Metadados recebidos pelo destinatário
  public static $STA_SITUACAO_TRAMITE_COMPONENTES_RECEBIDOS_DESTINATARIO = 4; // Componentes digitais recebidos pelo destinatário
  public static $STA_SITUACAO_TRAMITE_RECIBO_ENVIADO_DESTINATARIO = 5;        // Recibo de conclusão do trâmite enviado pelo destinatário do processo
  public static $STA_SITUACAO_TRAMITE_RECIBO_RECEBIDO_REMETENTE = 6;          // Recibo de conclusão do trâmite recebido pelo remetente do processo
  public static $STA_SITUACAO_TRAMITE_CANCELADO = 7;                          // Trâmite do processo ou documento cancelado pelo usuário (Qualquer situação diferente de 5 e 6)
  public static $STA_SITUACAO_TRAMITE_RECUSADO = 8;                           // Trâmite do processo recusado pelo destinatário (Situações 2, 3, 4)
  public static $STA_SITUACAO_TRAMITE_CIENCIA_RECUSA = 9;                     // Remetente ciente da recusa do trâmite
  public static $STA_SITUACAO_TRAMITE_CANCELADO_AUTOMATICAMENTE = 10;

  // Erro do Tramita GOV.BR para novo envio de NRE que ainda possui tramite em andamento
  public static $COD_ERRO_TRAMITE_EM_ANDAMENTO = '0044';
  // Erro do Tramita GOV.BR para hash de componente digital divergente, tambem devolvido quando o envio anterior
  // do processo ainda nao foi concluido
  public static $COD_ERRO_HASH_COMPONENTE_NAO_CONFERE = '0047';

    /* TIPO DE TRÂMITE EXTERNO DE PROCESSO */
  public static $STA_TIPO_TRAMITE_ENVIO = 'E'; // Trâmite de ENVIO de processo externo
  public static $STA_TIPO_TRAMITE_RECEBIMENTO = 'R'; // Trâmite de RECEBIMENTO de processo externo

  public static $STA_TIPO_RECIBO_ENVIO = '1'; // Recibo de envio
  public static $STA_TIPO_RECIBO_CONCLUSAO_ENVIADO = '2'; // Recibo de recebimento enviado
  public static $STA_TIPO_RECIBO_CONCLUSAO_RECEBIDO = '3'; // Recibo de recebimento recebido

    /* OPERAÇÕES DO HISTÓRICO DO PROCESSO */
    // 02 a 18 estão registrados na tabela rel_tarefa_operacao
  public static $OP_OPERACAO_REGISTRO = "01";

    // 5 minutos de timeout para requisições via webservice
    const WS_TIMEOUT_CONEXAO = 300;
    const WS_ESPERA_RECONEXAO = 5;
    const WS_TENTATIVAS_ERRO = 3;
    const WS_TAMANHO_BLOCO_TRANSFERENCIA = 50;

    const ALGORITMO_HASH_DOCUMENTO = 'SHA256';

    /**
    * Motivo para recusar de tramite de componente digital pelo formato
    */
    const MTV_RCSR_TRAM_CD_FORMATO = '01';

    /**
    * Motivo para recusar de tramite de componente digital que está corrompido
    */
    const MTV_RCSR_TRAM_CD_CORROMPIDO = '02';

    /**
    * Motivo para recusar de tramite de componente digital que não foi enviado
    */
    const MTV_RCSR_TRAM_CD_FALTA = '03';

    /**
    * Espécie documentoal não mapeada
    */
    const MTV_RCSR_TRAM_CD_ESPECIE_NAO_MAPEADA = '04';

    /**
    * Motivo para recusar de tramite de componente digital
    */
    const MTV_RCSR_TRAM_CD_OUTROU = '99';

  public static $MOTIVOS_RECUSA = ["01"  => "Formato de componente digital não suportado", "02" => "Componente digital corrompido", "03" => "Falta de componentes digitais", "04" => "Espécie documental não mapeada no destinatário", "99" => "Outro"];

    private $strEnderecoWebService;
    private $numTentativasErro;
    private $strLocalCert;
    private $strLocalCertPassword;

    private $strClientGuzzle;
    private $strBaseUri;
    private $arrheaders;

  /**
   * Cache, por requisição, do primeiro trâmite concluído de cada processo.
   *
   * Evita repetir as consultas ao Barramento feitas por consultarPrimeiroTramiteConcluido()
   * quando a mesma página pergunta pela natureza do trâmite inicial e pela unidade de envio.
   *
   * Só guarda resultado encontrado: o primeiro trâmite concluído é o de menor IDT e não muda
   * depois (trâmite concluído não volta atrás), enquanto a ausência de trâmite concluído é
   * temporária - um trâmite em andamento conclui a qualquer momento, inclusive no meio da
   * execução dos monitoramentos, que não terminam a cada requisição.
   *
   * @var array<string, array>
   */
  private static $arrCachePrimeiroTramiteConcluido = [];

  /**
   * Teto de processos no cache acima. Os monitoramentos não terminam a cada requisição e os
   * metadados do trâmite são volumosos; sem teto o cache cresceria sem parar no worker.
   */
  private static $numMaxCachePrimeiroTramiteConcluido = 500;

  public function __construct() 
    {
      $objConfiguracaoModPEN = ConfiguracaoModPEN::getInstance();
      $strEnderecoWebService = $objConfiguracaoModPEN->getValor("PEN", "WebService");
      $strLocalizacaoCertificadoDigital = $objConfiguracaoModPEN->getValor("PEN", "LocalizacaoCertificado");
      $strSenhaCertificadoDigital = $objConfiguracaoModPEN->getValor("PEN", "SenhaCertificado");
      $numTentativasErro = $objConfiguracaoModPEN->getValor("PEN", "NumeroTentativasErro", false, self::WS_TENTATIVAS_ERRO);
      $numTentativasErro = (is_numeric($numTentativasErro)) ? intval($numTentativasErro) : self::WS_TENTATIVAS_ERRO;
  
      $this->strEnderecoWebService = $strEnderecoWebService;
      $this->strLocalCert = $strLocalizacaoCertificadoDigital;
      $this->strLocalCertPassword = $strSenhaCertificadoDigital;
      $this->numTentativasErro = $numTentativasErro;

      $this->strBaseUri = $strEnderecoWebService;
      $this->arrheaders = [
      'Accept' => '*/*',
      'Content-Type' => 'application/json',
      ];

      $arrGuzzleConfig = [
        'base_uri' => $this->strBaseUri,
        'timeout'  => self::WS_TIMEOUT_CONEXAO,
        'headers'  => $this->arrheaders,
        'cert'     => [$strLocalizacaoCertificadoDigital, $strSenhaCertificadoDigital],
        ];

      $objInfraParametro = new InfraParametro(BancoSEI::getInstance());
      $bolSalvaLogs = $objInfraParametro->getValor('MOD_SEI_PEN_SALVA_HTTP_LOGS', false, 0);

      if ($bolSalvaLogs) {
        $arrGuzzleConfig['handler'] = $this->getStackParaLog();
      }
      
      $this->strClientGuzzle = new Client($arrGuzzleConfig);
  }

  protected function inicializarObjInfraIBanco()
    {
      return BancoSEI::getInstance();
  }

  private function getObjPenWs()
    {
    if($this->objPenWs == null) {

      if (InfraString::isBolVazia($this->strEnderecoWebService)) {
        throw new InfraException('Endereço do serviço de integração do Tramita GOV.BR não informado.');
      }

      if (InfraString::isBolVazia($this->strLocalCertPassword)) {
          throw new InfraException('Dados de autenticação do serviço de integração do Tramita.GOV.BR não informados.');
      }

      // Validar disponibilidade do serviço 
      $endpoint = $this->strEnderecoWebService . 'healthcheck';

      try{
        $response = $this->strClientGuzzle->request('GET', $endpoint);

        if ($response->getStatusCode() !== 200) {
          throw new \RuntimeException('Falha ao conectar com o serviço REST');
        }
      } catch (RequestException $e) {
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        $mensagem = "Falha de comunicação com o Tramita GOV.BR: " . $detalhes;
        throw new \Exception($mensagem);
      }
    }
  }

  /**
   * Verifica se pode solicitar a reprodução do último trâmite de um processo eletrônico
   *
   * @param  int  $dblIdProcedimento
   * @return bool
   */
  public static function podeSolicitarReproducaoUltimoTramite($dblIdProcedimento)
  {
    return false;
    // $processoExpedido = ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO);
    // $processoRecebido = ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_RECEBIDO);
    // $processoTramiteCancelado = ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_CANCELADO);
    // $processoTramiteRecusado = ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_RECUSADO);
    // $processoAbortado = ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_ABORTADO);

    // $arrTiProcessoEletronico = [
    //   $processoExpedido,
    //   $processoRecebido,
    //   $processoTramiteCancelado,
    //   $processoTramiteRecusado,
    //   $processoAbortado,
    // ];

    // $objAtividadeDTO = new AtividadeDTO();
    // $objAtividadeDTO->setDblIdProtocolo($dblIdProcedimento);
    // $objAtividadeDTO->setNumIdTarefa($arrTiProcessoEletronico, InfraDTO::$OPER_IN);
    // $objAtividadeDTO->setOrdDthAbertura(InfraDTO::$TIPO_ORDENACAO_DESC);
    // $objAtividadeDTO->setNumMaxRegistrosRetorno(1);
    // $objAtividadeDTO->retNumIdAtividade();
    // $objAtividadeDTO->retNumIdTarefa();
    // $objAtividadeDTO->retDblIdProcedimentoProtocolo();
  
    // $objAtividadeRN = new AtividadeRN();
    // $objAtividadeDTO = $objAtividadeRN->consultarRN0033($objAtividadeDTO);

    // if ($objAtividadeDTO !== null) {
    //   $naoPodeSolicitarReproducaoUltimoTramite = [
    //     $processoExpedido, $processoTramiteCancelado, $processoTramiteRecusado, $processoAbortado
    //   ];
    //   if (in_array($objAtividadeDTO->getNumIdTarefa(), $naoPodeSolicitarReproducaoUltimoTramite)) {
    //     return false;
    //   }
    // }

    // return true;
  }

    /**
     * Consulta a lista de repositório de estruturas disponíveis no Barramento de Serviços do PEN
     *
     * @param int $numIdentificacaoDoRepositorioDeEstruturas Código de identificação do repositório de estruturas do PEN
     */
  public function consultarRepositoriosDeEstruturas($numIdentificacaoDoRepositorioDeEstruturas)
    {
      $objRepositorioDTO = null;
      $endpoint = 'repositorios-de-estruturas';
    try {
        $parametros = [
        'ativo' => true
        ];
        $arrResultado = $this->get($endpoint, $parametros);

        if (isset($arrResultado)) {
          foreach ($arrResultado as $repositorio) {
            if ($repositorio->id == $numIdentificacaoDoRepositorioDeEstruturas) {
              $objRepositorioDTO = new RepositorioDTO();
              $objRepositorioDTO->setNumId($repositorio->id);
              $objRepositorioDTO->setStrNome(mb_convert_encoding($repositorio->nome, 'ISO-8859-1', 'UTF-8'));
              $objRepositorioDTO->setBolAtivo($repositorio->ativo);
            }
          }
        }
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção dos Repositórios de Estruturas Organizacionais";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }

      return $objRepositorioDTO;
  }

    /**
     * Lista todo os repositórios de estruturas disponíveis no Barramento de Serviços do PEN
     *
     * @return void
     */
  public function listarRepositoriosDeEstruturas($ativo = true)
    {
      $arrObjRepositorioDTO = [];
      $endpoint = 'repositorios-de-estruturas';
    
    try {
        $parametros = [
            'ativos' => $ativo
        ];
    
        $arrResultado = $this->get($endpoint, $parametros);
    
        if (isset($arrResultado)) {
          foreach ($arrResultado as $repositorio) {
              $objRepositorioDTO = new RepositorioDTO();
              $objRepositorioDTO->setNumId($repositorio->id);
              $objRepositorioDTO->setStrNome(mb_convert_encoding($repositorio->nome, 'ISO-8859-1', 'UTF-8'));
              $objRepositorioDTO->setBolAtivo($repositorio->ativo);
              $arrObjRepositorioDTO[] = $objRepositorioDTO;
          }
        }
    }  catch(Exception $e) {
        $mensagem = "Falha na obtenção dos Repositórios de Estruturas Organizacionais";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
    
      return $arrObjRepositorioDTO;
  }
    /**
     * Método responsável por consultar as estruturas das unidades externas no barramento.
     *
     * @param  int  $idRepositorioEstrutura
     * @param  int  $numeroDeIdentificacaoDaEstrutura
     * @param  bool $bolRetornoRaw
     * @throws InfraException
     * @return EstruturaDTO
     */
  public function consultarEstrutura($idRepositorioEstrutura, $numeroDeIdentificacaoDaEstrutura, $bolRetornoRaw = false)
    {
      $endpoint = "repositorios-de-estruturas/{$idRepositorioEstrutura}/estruturas-organizacionais/$numeroDeIdentificacaoDaEstrutura";
    try {

        $parametros = [];
        $arrResultado = $this->get($endpoint, $parametros);

      if ($bolRetornoRaw !== false) {
        $arrResultado->nome = mb_convert_encoding($arrResultado->nome, 'ISO-8859-1', 'UTF-8');
        $arrResultado->sigla = mb_convert_encoding($arrResultado->sigla, 'ISO-8859-1', 'UTF-8');

        if (isset($arrResultado->hierarquia) && is_array($arrResultado->hierarquia)) {
          foreach ($arrResultado->hierarquia as &$arrHierarquia) {
            $arrHierarquia->nome = mb_convert_encoding($arrHierarquia->nome, 'ISO-8859-1', 'UTF-8');
          }
        }

        return $this->converterArrayParaObjeto($arrResultado);
      }

        $objEstruturaDTO = new EstruturaDTO();
        $objEstruturaDTO->setNumNumeroDeIdentificacaoDaEstrutura($arrResultado->numeroDeIdentificacaoDaEstrutura);
        $objEstruturaDTO->setStrNome(mb_convert_encoding($arrResultado->nome, 'ISO-8859-1', 'UTF-8'));
        $objEstruturaDTO->setStrSigla(mb_convert_encoding($arrResultado->sigla, 'ISO-8859-1', 'UTF-8'));
        $objEstruturaDTO->setBolAtivo($arrResultado->ativo);
        $objEstruturaDTO->setBolAptoParaReceberTramites($arrResultado->aptoParaReceberTramites);
        $objEstruturaDTO->setStrCodigoNoOrgaoEntidade($arrResultado->codigoNoOrgaoEntidade);

        return $objEstruturaDTO;
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

      /**
       * Método responsável por recuperar pela estutura pai a estrutura de filhos de uma unidade
       *
       * @param  $idRepositorioEstrutura
       * @param  bool $bolRetornoRaw
       * @return array
       * @throws InfraException
       */
  public function consultarEstruturasPorEstruturaPai($idRepositorioEstrutura, $numeroDeIdentificacaoDaEstrutura = null, $bolRetornoRaw = false)
    {
    try {
        $estruturasUnidades = null;
      if (is_null($numeroDeIdentificacaoDaEstrutura)) {
        $estruturasUnidades = $this->validarRestricaoUnidadesCadastradas($idRepositorioEstrutura);
      }

      if (is_null($estruturasUnidades)) {
          $estruturasUnidades = $this->buscarEstruturasPorEstruturaPai($idRepositorioEstrutura, $numeroDeIdentificacaoDaEstrutura);
      }

        //Cria um array com os nomes da unidades para realizar a ordenação das mesmas
        $nomesUnidades = [];
      foreach ($estruturasUnidades as $estrutura) {
          $nomesUnidades[] = $estrutura->nome;
      }

        //Ordena as unidades pelo nome
        array_multisort($nomesUnidades, SORT_ASC, $estruturasUnidades);

        return $estruturasUnidades;
    }
    catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

    /**
     * Lista estruturas de um repositório de estruturas.
     *
     * @param  int    $idRepositorioEstrutura                         ID do repositório de estruturas.
     * @param  string $nome
     * @param  int    $numeroDeIdentificacaoDaEstruturaRaizDaConsulta 
     * @param  string $nomeUnidade 
     * @param  string $siglaUnidade 
     * @param  int    $offset                                         Offset 
     * @param  int    $registrosPorPagina 
     * @param  bool   $parBolPermiteRecebimento 
     * @param  bool   $parBolPermiteEnvio
     * @throws InfraException 
     * @return EstruturaDTO 
     */
  public function listarEstruturas(
        $idRepositorioEstrutura,
        $nome = '',
        $numeroDeIdentificacaoDaEstruturaRaizDaConsulta = null,
        $nomeUnidade = null,
        $siglaUnidade = null,
        $offset = null,
        $registrosPorPagina = null,
        $parBolPermiteRecebimento = null,
        $parBolPermiteEnvio = null
    ) {
      $arrObjEstruturaDTO = [];
    try {
        $idRepositorioEstrutura = filter_var($idRepositorioEstrutura, FILTER_SANITIZE_NUMBER_INT);
      if (!$idRepositorioEstrutura) {
        throw new InfraException('Repositório de Estruturas inválido');
      }

        $parametros = [
        'apenasAtivas' => true,
        'identificacaoDoRepositorioDeEstruturas' => $idRepositorioEstrutura,
        'sigla' => $siglaUnidade,
        'nome' => $nomeUnidade,
        'permiteRecebimento' => $parBolPermiteRecebimento,
        'permiteEnvio' => $parBolPermiteEnvio,
        'numeroDeIdentificacaoDaEstruturaRaizDaConsulta' => $numeroDeIdentificacaoDaEstruturaRaizDaConsulta ?: $nome,
        'registroInicial' => $offset,
        'quantidadeDeRegistros' => $registrosPorPagina,
        ];

        $arrResultado = $this->consultarEstruturas($idRepositorioEstrutura, $parametros);

        if ($arrResultado['totalDeRegistros'] > 0) {

          foreach ($arrResultado['estruturas'] as $estrutura) {
              $objEstruturaDTO = new EstruturaDTO();
              $objEstruturaDTO->setNumNumeroDeIdentificacaoDaEstrutura($estrutura['numeroDeIdentificacaoDaEstrutura']);
              $objEstruturaDTO->setStrNome(mb_convert_encoding($estrutura['nome'], 'ISO-8859-1', 'UTF-8'));
              $objEstruturaDTO->setStrSigla(mb_convert_encoding($estrutura['sigla'], 'ISO-8859-1', 'UTF-8'));
              $objEstruturaDTO->setBolAtivo($estrutura['ativo']);
              $objEstruturaDTO->setBolAptoParaReceberTramites($estrutura['aptoParaReceberTramites']);
              $objEstruturaDTO->setStrCodigoNoOrgaoEntidade($estrutura['codigoNoOrgaoEntidade']);
              $objEstruturaDTO->setNumTotalDeRegistros($arrResultado['totalDeRegistros']);

              $arrHerarquia = array_map(
                  function ($nivel) {
                      return mb_convert_encoding($nivel['sigla'], 'ISO-8859-1', 'UTF-8');
                  }, $estrutura['hierarquia'] ?: []
              );

              $objEstruturaDTO->setArrHierarquia($arrHerarquia);

              $arrObjEstruturaDTO[] = $objEstruturaDTO;
          }
        }
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }

      return $arrObjEstruturaDTO;
  }


      /**
       * Lista estruturas de um repositório de estruturas.
       *
       * @param  int    $idRepositorioEstrutura                         ID do repositório de estruturas.
       * @param  string $nome
       * @param  int    $numeroDeIdentificacaoDaEstruturaRaizDaConsulta 
       * @param  string $nomeUnidade 
       * @param  string $siglaUnidade 
       * @param  int    $offset                                         Offset 
       * @param  int    $registrosPorPagina 
       * @param  bool   $parBolPermiteRecebimento 
       * @param  bool   $parBolPermiteEnvio
       * @throws InfraException 
       * @return EstruturaDTO 
       */
  public function buscarEstrutura(
        $idRepositorioEstrutura,
        $nome = '',
        $numeroDeIdentificacaoDaEstruturaRaizDaConsulta = null,
        $nomeUnidade = null,
        $siglaUnidade = null,
        $offset = null,
        $registrosPorPagina = null,
        $parBolPermiteRecebimento = null,
        $parBolPermiteEnvio = null
    ) {
    try {
        $idRepositorioEstrutura = filter_var($idRepositorioEstrutura, FILTER_SANITIZE_NUMBER_INT);
      if (!$idRepositorioEstrutura) {
        throw new InfraException('Repositório de Estruturas inválido');
      }

        $rh = $numeroDeIdentificacaoDaEstruturaRaizDaConsulta ?: $nome;

        $estrutura = $this->buscarEstruturaRest($idRepositorioEstrutura, $rh);

      if ($estrutura !== null) {

          $objEstruturaDTO = new EstruturaDTO();
          $objEstruturaDTO->setNumNumeroDeIdentificacaoDaEstrutura($estrutura->numeroDeIdentificacaoDaEstrutura);
          $objEstruturaDTO->setStrNome(mb_convert_encoding($estrutura->nome, 'ISO-8859-1', 'UTF-8'));
          $objEstruturaDTO->setStrSigla(mb_convert_encoding($estrutura->sigla, 'ISO-8859-1', 'UTF-8'));
          $objEstruturaDTO->setBolAtivo($estrutura->ativo);
          $objEstruturaDTO->setBolAptoParaReceberTramites($estrutura->aptoParaReceberTramites);
          $objEstruturaDTO->setStrCodigoNoOrgaoEntidade($estrutura->codigoNoOrgaoEntidade);

          $arrHerarquia = array_map(
              function ($nivel) {
                  return mb_convert_encoding($nivel->sigla, 'ISO-8859-1', 'UTF-8');
              }, $estrutura->hierarquia ?: []
          );

          $objEstruturaDTO->setArrHierarquia($arrHerarquia);

          return $objEstruturaDTO;
      }

        return null;
    } catch (Exception $e) {
        throw new InfraException("Falha na obtenção de unidades externas");
    }
  }

    /**
     * Verifica se o repositório de estruturas possui limitação de repositórios/unidades mapeadas
     *
     * @param  $idRepositorioEstrutura
     * @return array|null
     */
  protected function validarRestricaoUnidadesCadastradas($idRepositorioEstrutura)
    {
      //Verificar limitação de repositórios/unidades mapeadas
      $arrEstruturasCadastradas = null;
    try {
        $objUnidadeDTO = new PenUnidadeDTO();
        $objUnidadeDTO->retNumIdUnidadeRH();
        $objUnidadeDTO->retNumIdUnidade();
        $objUnidadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());

        $objUnidadeRN = new UnidadeRN();
        $objUnidadeDTO = $objUnidadeRN->consultarRN0125($objUnidadeDTO);

        $objPenUnidadeRestricaoDTO = new PenUnidadeRestricaoDTO();
        $objPenUnidadeRestricaoDTO->setNumIdUnidade($objUnidadeDTO->getNumIdUnidade());
        $objPenUnidadeRestricaoDTO->setNumIdUnidadeRH($objUnidadeDTO->getNumIdUnidadeRH());
        $objPenUnidadeRestricaoDTO->setNumIdUnidadeRestricao($idRepositorioEstrutura);
        $objPenUnidadeRestricaoDTO->setNumIdUnidadeRHRestricao(null, InfraDTO::$OPER_DIFERENTE);
        $objPenUnidadeRestricaoDTO->retNumIdUnidadeRHRestricao();
        $objPenUnidadeRestricaoDTO->retStrNomeUnidadeRHRestricao();

        $objPenUnidadeRestricaoRN = new PenUnidadeRestricaoRN();
        $restricaoCadastrada = $objPenUnidadeRestricaoRN->contar($objPenUnidadeRestricaoDTO);
        $restricaoCadastrada = $restricaoCadastrada > 0;

      if ($restricaoCadastrada) {
        $arrEstruturasCadastradas = [];
        $arrEstruturas = $objPenUnidadeRestricaoRN->listar($objPenUnidadeRestricaoDTO);
        $parametros = new stdClass();
        $parametros->filtroDeEstruturas = new stdClass();
        $parametros->filtroDeEstruturas->identificacaoDoRepositorioDeEstruturas = $idRepositorioEstrutura;
        $parametros->filtroDeEstruturas->apenasAtivas = true;
        foreach ($arrEstruturas as $unidade) {
          if ($unidade->getNumIdUnidadeRHRestricao() != null) {
            $parametros->filtroDeEstruturas->numeroDeIdentificacaoDaEstrutura = $unidade->getNumIdUnidadeRHRestricao();
            $result = $this->tentarNovamenteSobErroHTTP(
              function ($objPenWs) use ($parametros) {
                  return $objPenWs->consultarEstruturas($parametros);
              }
            );

            if ($result->estruturasEncontradas->totalDeRegistros == 0) {
              continue;
            }

            if ($result->estruturasEncontradas->totalDeRegistros > 1) {
              foreach ($result->estruturasEncontradas->estrutura as $value) {
                $arrEstruturasCadastradas[] = $value;
              }
            } else {
                  $arrEstruturasCadastradas[] = $result->estruturasEncontradas->estrutura;
            }
          }
        }
      }
    } catch (Exception $e) {
    }

      return $arrEstruturasCadastradas;
  }

    /**
     * Busca estruturas por estrutura pai
     *
     * @param  $idRepositorioEstrutura
     * @param  null|string $numeroDeIdentificacaoDaEstrutura
     * @return array
     */
  protected function buscarEstruturasPorEstruturaPai($idRepositorioEstrutura, $numeroDeIdentificacaoDaEstrutura = null)
    {
      $parametros = new stdClass();
      $parametros->filtroDeEstruturasPorEstruturaPai = new stdClass();
      $parametros->filtroDeEstruturasPorEstruturaPai->identificacaoDoRepositorioDeEstruturas = $idRepositorioEstrutura;

    if(!is_null($numeroDeIdentificacaoDaEstrutura)) {
        $parametros->filtroDeEstruturasPorEstruturaPai->numeroDeIdentificacaoDaEstrutura = $numeroDeIdentificacaoDaEstrutura;
    }

      $parametros->filtroDeEstruturasPorEstruturaPai->apenasAtivas = true;
      $result = $this->tentarNovamenteSobErroHTTP(
          function ($objPenWs) use ($parametros) {
              return $objPenWs->consultarEstruturasPorEstruturaPai($parametros);
          }
      );

      return is_array($result->estruturasEncontradasNoFiltroPorEstruturaPai->estrutura)
      ? $result->estruturasEncontradasNoFiltroPorEstruturaPai->estrutura
      : [$result->estruturasEncontradasNoFiltroPorEstruturaPai->estrutura];
  }

  public function listarEstruturasBuscaTextual(
        $idRepositorioEstrutura,
        $nome = '',
        $numeroDeIdentificacaoDaEstruturaRaizDaConsulta = null,
        $nomeUnidade = null,
        $siglaUnidade = null,
        $offset = null,
        $registrosPorPagina = null,
        $parBolPermiteRecebimento = null,
        $parBolPermiteEnvio = null
    ) {
      $arrObjEstruturaDTO = [];

    try {
        $idRepositorioEstrutura = filter_var($idRepositorioEstrutura, FILTER_SANITIZE_NUMBER_INT);
      if (!$idRepositorioEstrutura) {
        throw new InfraException("Repositório de Estruturas inválido");
      }

        $parametros = [
        'apenasAtivas' => true,
        'identificacaoDoRepositorioDeEstruturas' => $idRepositorioEstrutura,
        'sigla' => $siglaUnidade,
        'nome' => $nomeUnidade,
        'permiteRecebimento' => $parBolPermiteRecebimento,
        'permiteEnvio' => $parBolPermiteEnvio,
        'numeroDeIdentificacaoDaEstruturaRaizDaConsulta' => $numeroDeIdentificacaoDaEstruturaRaizDaConsulta ?: $nome,
        'registroInicial' => $offset,
        'quantidadeDeRegistros' => $registrosPorPagina,
        ];

        $arrResultado = $this->consultarEstruturas($idRepositorioEstrutura, $parametros);

        if ($arrResultado['totalDeRegistros'] > 0) {

          foreach ($arrResultado['estruturas'] as $estrutura) {
              $objEstruturaDTO = new EstruturaDTO();
              $objEstruturaDTO->setNumNumeroDeIdentificacaoDaEstrutura($estrutura['numeroDeIdentificacaoDaEstrutura']);
              $objEstruturaDTO->setStrNome(mb_convert_encoding($estrutura['nome'], 'ISO-8859-1', 'UTF-8'));
              $objEstruturaDTO->setStrSigla(mb_convert_encoding($estrutura['sigla'], 'ISO-8859-1', 'UTF-8'));
              $objEstruturaDTO->setBolAtivo($estrutura['ativo']);
              $objEstruturaDTO->setBolAptoParaReceberTramites($estrutura['aptoParaReceberTramites']);
              $objEstruturaDTO->setStrCodigoNoOrgaoEntidade($estrutura['codigoNoOrgaoEntidade']);
              $objEstruturaDTO->setNumTotalDeRegistros($arrResultado['totalDeRegistros']);

              $arrHerarquia = array_map(
                  function ($nivel) {
                      return mb_convert_encoding($nivel['sigla'], 'ISO-8859-1', 'UTF-8');
                  }, $estrutura['hierarquia'] ?: []
              );

              $objEstruturaDTO->setArrHierarquia($arrHerarquia);

              $arrObjEstruturaDTO[] = $objEstruturaDTO;
          }
        }
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }

      return $arrObjEstruturaDTO;
  }

  public function listarEstruturasAutoCompletar(
        $idRepositorioEstrutura,
        $nome = '',
        $numeroDeIdentificacaoDaEstruturaRaizDaConsulta = null,
        $nomeUnidade = null,
        $siglaUnidade = null,
        $offset = null,
        $registrosPorPagina = null,
        $parBolPermiteRecebimento = null,
        $parBolPermiteEnvio = null
    ) {
      $arrObjEstruturaDTO = ['diferencaDeRegistros' => 0, 'itens' => []];
    
    try {
        $idRepositorioEstrutura = filter_var($idRepositorioEstrutura, FILTER_SANITIZE_NUMBER_INT);
      if (!$idRepositorioEstrutura) {
        throw new InfraException("Módulo do Tramita: Repositório de Estruturas inválido");
      }
        
        $parametros = [
        'identificacaoDoRepositorioDeEstruturas' => $idRepositorioEstrutura,
        'apenasAtivas' => true,
        'numeroDeIdentificacaoDaEstruturaRaizDaConsulta' => $numeroDeIdentificacaoDaEstruturaRaizDaConsulta,
        'sigla' => $siglaUnidade ?: null,
        'nome' => !is_null($nomeUnidade) ? mb_convert_encoding($nomeUnidade, 'UTF-8', 'ISO-8859-1') : (is_null($numeroDeIdentificacaoDaEstruturaRaizDaConsulta) && !is_null($nome) ? (is_numeric($nome) ? intval($nome) : mb_convert_encoding($nome, 'UTF-8', 'ISO-8859-1')) : null),
        'registroInicial' => !is_null($registrosPorPagina) && !is_null($offset) ? $offset : null,
        'quantidadeDeRegistros' => !is_null($registrosPorPagina) && !is_null($offset) ? $registrosPorPagina : null,
        'permiteRecebimento' => $parBolPermiteRecebimento ?: null,
        'permiteEnvio' => $parBolPermiteEnvio ?: null
        ];
          
        $parametros = array_filter(
            $parametros, function ($value) {
                return !is_null($value);
            }
        );
    
        
      if (is_numeric($nome)) {
        $arrResultado = $this->consultarEstruturaSimples($idRepositorioEstrutura, $nome);
      } else{
        $arrResultado = $this->consultarEstruturas($idRepositorioEstrutura, $parametros);
      }

      if ($arrResultado->totalDeRegistros > 0) {
        foreach ($arrResultado->estruturas as $estrutura) {
    
            $objEstruturaDTO = new EstruturaDTO();
            $objEstruturaDTO->setNumNumeroDeIdentificacaoDaEstrutura($estrutura->numeroDeIdentificacaoDaEstrutura);
            $objEstruturaDTO->setStrNome(mb_convert_encoding($estrutura->nome, 'UTF-8'));
            $objEstruturaDTO->setStrSigla(mb_convert_encoding($estrutura->sigla, 'UTF-8'));
            $objEstruturaDTO->setBolAtivo($estrutura->ativo);
            $objEstruturaDTO->setBolAptoParaReceberTramites($estrutura->aptoParaReceberTramites);
            $objEstruturaDTO->setStrCodigoNoOrgaoEntidade($estrutura->codigoNoOrgaoEntidade);
            $objEstruturaDTO->setNumTotalDeRegistros($arrResultado->totalDeRegistros);
            
            $arrHerarquia = array_map(
                function ($nivel) {
                    return mb_convert_encoding($nivel->sigla, 'UTF-8');
                }, $estrutura->hierarquia ?: []
            );
                
            $objEstruturaDTO->setArrHierarquia($arrHerarquia);
            
            $arrObjEstruturaDTO["itens"][] = $objEstruturaDTO;
        }
            
        $totalDeRegistros = $arrResultado->totalDeRegistros;
        $arrObjEstruturaDTO["diferencaDeRegistros"] = $totalDeRegistros > count($arrObjEstruturaDTO["itens"]) ?
        $totalDeRegistros - count($arrObjEstruturaDTO["itens"]) : 0;
      }
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
    
      return $arrObjEstruturaDTO;
  }


  public function consultarMotivosUrgencia()
    {
      $endpoint = 'motivosUrgencia';
    try {
        $parametros = [];
  
        $arrResultado = $this->get($endpoint, $parametros);
        $arrMotivosUrgencia = [];
      if (isset($arrResultado)) {
        $count = count($arrResultado->motivosUrgencia);    
        for ($i = 0; $i < $count; $i++) {
            $codigo = $i + 1; 
            $arrMotivosUrgencia[$codigo] = mb_convert_encoding($arrResultado->motivosUrgencia[$i]->descricao, 'ISO-8859-1', 'UTF-8');
        }
      }
  
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  
      return $arrMotivosUrgencia;
  }

    /**
     * Busca as espécies documentais aceitas pelo Barramento de Serviços do PEN
     *
     * As espécies aceitas estão registradas no WSDL do serviço e são obtidas a partir de análise deste descritor do serviço
     *
     * @return array
     */
  public function consultarEspeciesDocumentais()
    {
      $endpoint = 'especies';
    try {
        $parametros = [];

        $arrResultado = $this->get($endpoint, $parametros);
        $arrEspecies = [];
      if (isset($arrResultado)) {
        $count = count($arrResultado->especies);
        for ($i = 0; $i < $count; $i++) {
            $codigo = intval($arrResultado->especies[$i]->codigo);
            $arrEspecies[$codigo] = mb_convert_encoding($arrResultado->especies[$i]->nomeNoProdutor, 'ISO-8859-1', 'UTF-8');
        }
      }

    } catch (Exception $e) {
        $mensagem = "Módulo do Tramita: Não foi encontrado nenhuma espécie documental.";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }

      return $arrEspecies;
  }

  public function enviarProcessoREST($parametros)
    {       
      $endpoint = "tramites/processo";
    try {
        return $this->post($endpoint, $parametros['novoTramiteDeProcesso']);

    } catch (Exception $e) {

        $mensagem = "Falha no envio externo do processo. Verifique log de erros do sistema para maiores informações.";
        $erroRequest = json_decode($e->getMessage());
      if ($erroRequest != null) {
          $mensagem = "Falha no envio externo do processo. Erro: {$erroRequest->codigoErro} - {$erroRequest->message}";
      }
        $mensagem = mb_convert_encoding($mensagem, 'ISO-8859-1', 'UTF-8');

        $strCodigoErro = isset($erroRequest->codigoErro) ? (string) $erroRequest->codigoErro : null;
        $strProtocolo = $parametros['novoTramiteDeProcesso']['processo']['protocolo'] ?? '';
        $bolMultiplosOrgaos = $this->isCabecalhoEnvioMultiplosOrgaos($parametros['novoTramiteDeProcesso']['cabecalho'] ?? []);
      if ($this->isFalhaEnvioPorTramiteEmAndamento($strCodigoErro, $strProtocolo, $parametros['dblIdProcedimento'] ?? null, $bolMultiplosOrgaos)) {
          $strMensagemValidacao = sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_TRAMITE_EM_ANDAMENTO, $strProtocolo);
          LogSEI::getInstance()->gravar($strMensagemValidacao . ' Detalhes: ' . $mensagem, InfraLog::$ERRO);

          $objInfraException = new InfraException();
          $objInfraException->adicionarValidacao($strMensagemValidacao);
          $objInfraException->lancarValidacoes();
      }

        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);

    }
  }

  public function listarPendencias($bolTodasPendencias)
    {
      $endpoint = 'tramites/pendentes';
      $arrObjPendenciaDTO = [];

    try {
        $parametros = [
        'todas' => $bolTodasPendencias 
        ];

        $arrResultado = $this->get($endpoint, $parametros);

        if (!is_null($arrResultado)) {
          foreach ($arrResultado as $strPendencia) {
              $pendenciaDTO = new PendenciaDTO();
              $pendenciaDTO->setNumIdentificacaoTramite($strPendencia->IDT);
              $pendenciaDTO->setStrStatus($strPendencia->status);
              $arrObjPendenciaDTO[] = $pendenciaDTO;
          }
        } 

    } catch (Exception $e) {
        $mensagem = "Falha na listagem de pendências de trâmite de processos";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }

      return $arrObjPendenciaDTO;
  }

  /**
   * Identifica se a recusa do envio pelo Tramita GOV.BR decorre de tramite anterior ainda em andamento
   *
   * @param  string|null $parStrCodigoErro Codigo de erro devolvido pelo Tramita GOV.BR
   * @param  string $parStrProtocolo Numero do processo enviado
   * @param  int|null $parDblIdProcedimento Identificador do processo, usado para obter os NREs ja utilizados
   * @param  bool $parBolMultiplosOrgaos Indica envio de processo aberto/sincronizado (multiplosOrgaos)
   * @return bool
   */
  protected function isFalhaEnvioPorTramiteEmAndamento($parStrCodigoErro, $parStrProtocolo, $parDblIdProcedimento = null, $parBolMultiplosOrgaos = false)
    {
    if ($parStrCodigoErro == self::$COD_ERRO_TRAMITE_EM_ANDAMENTO) {
        return (bool) $parBolMultiplosOrgaos;
    }

    if ($parStrCodigoErro != self::$COD_ERRO_HASH_COMPONENTE_NAO_CONFERE) {
        return false;
    }

    try {
        $arrNumeroRegistro = !empty($parDblIdProcedimento) ? $this->listarNumerosRegistroProcedimento($parDblIdProcedimento) : [];
        return !is_null($this->consultarTramiteEmAndamento($parStrProtocolo, $arrNumeroRegistro));
    } catch (\Exception $e) {
        return false;
    }
  }

  /**
   * Identifica se o cabecalho do envio e de processo aberto/sincronizado (propriedade adicional multiplosOrgaos=true)
   *
   * @param  array $parArrCabecalho Cabecalho do novo tramite montado por construirCabecalho
   * @return bool
   */
  protected function isCabecalhoEnvioMultiplosOrgaos($parArrCabecalho)
    {
    foreach ((array) ($parArrCabecalho['propriedadesAdicionais'] ?? []) as $propriedade) {
        $propriedade = (array) $propriedade;
      if (($propriedade['chave'] ?? null) === 'multiplosOrgaos' && (string) ($propriedade['valor'] ?? '') === 'true') {
          return true;
      }
    }

      return false;
  }

  private function tratarFalhaWebService(Exception $fault)
    {

      $mensagem = InfraException::inspecionar($fault);
        
    if ($fault instanceof RequestException && $fault->hasResponse()) {

        $codigoErro = $fault->getResponse()->getStatusCode();
        $mensagemDoErro = $fault->getResponse()->getReasonPhrase();
        $mensagem = mb_convert_encoding($mensagem, 'ISO-8859-1', 'UTF-8');

        // Fixação de mensagem de erro para quando já existe um trâmite em andamento
      if ($codigoErro == "0044") {
        $mensagem = 'Processo já possui um trâmite em andamento.';
      }
    }

      return $mensagem;
  }


  public function construirCabecalho($strNumeroRegistro, $idRepositorioOrigem, $idUnidadeOrigem, $idRepositorioDestino,
        $idUnidadeDestino, $urgente = false, $motivoUrgencia = 0, $enviarTodosDocumentos = false, $dblIdProcedimento = null,
        $multiplosOrgaos = true
    ) {

      $cabecalho = [
        "remetente" => [
            "identificacaoDoRepositorioDeEstruturas" => $idRepositorioOrigem,
            "numeroDeIdentificacaoDaEstrutura" => $idUnidadeOrigem,
        ],
        "destinatario" => [
            "identificacaoDoRepositorioDeEstruturas" => $idRepositorioDestino,
            "numeroDeIdentificacaoDaEstrutura" => $idUnidadeDestino,
        ],
        "enviarApenasComponentesDigitaisPendentes" => !$enviarTodosDocumentos
      ];
    
      if (isset($urgente) && !empty($urgente)) {
          $cabecalho['urgencia'] = $urgente;
      }

      if (isset($motivoUrgencia) && !empty($motivoUrgencia)) {
          $cabecalho['motivoDaUrgencia'] = $urgente;
      }

      if (isset($strNumeroRegistro) && !empty($strNumeroRegistro)) {
          $cabecalho['NRE'] = $strNumeroRegistro;
      }


      $atribuirInformacoes = $this->atribuirInformacoesAssuntoREST($dblIdProcedimento);
      $atribuirInfoModulo = $this->atribuirInformacoesModuloREST();

      $cabecalho['propriedadesAdicionais'] = array_merge($atribuirInformacoes, $atribuirInfoModulo);

      if ($multiplosOrgaos) {
        $cabecalho['propriedadesAdicionais'][] = [
          'chave' => 'multiplosOrgaos',
          'valor' => "true"
        ];
      }

      return $cabecalho;
  }

  private function atribuirInformacoesModuloREST()
    {
    try{
        $arrInformacoeesModulo = [];
        $objInfraParametro = new InfraParametro(BancoSEI::getInstance());
         
        $arrInformacoeesModulo[] = [
          'chave' => 'MODULO_PEN_VERSAO',
          'valor' => $objInfraParametro->getValor('VERSAO_MODULO_PEN')
        ];
  
        return $arrInformacoeesModulo;
  
    }catch(Exception $e){
        $mensagem = "Erro ao obter versão do módulo PEN";
        throw new InfraException($mensagem, $e);
    }
  }



  private function atribuirInformacoesAssuntoREST($dblIdProcedimento)
    {

    try{

      if(!isset($dblIdProcedimento)) {
          throw new InfraException('Módulo do Tramita: Parâmetro $dblIdProcedimento não informado.');
      }

        $objRelProtocoloAssuntoDTO = new RelProtocoloAssuntoDTO();
        $objRelProtocoloAssuntoDTO->setDblIdProtocolo($dblIdProcedimento);
        $objRelProtocoloAssuntoDTO->retStrDescricaoAssunto();
        $objRelProtocoloAssuntoDTO->retNumIdAssunto();
        $objRelProtocoloAssuntoDTO->setOrdNumSequencia(InfraDTO::$TIPO_ORDENACAO_ASC);

        $objRelProtocoloAssuntoRN = new RelProtocoloAssuntoRN();
        $arrobjRelProtocoloAssuntoDTO = $objRelProtocoloAssuntoRN->listarRN0188($objRelProtocoloAssuntoDTO);

        $arrDadosAssunto = [];
        $contagem=1;
        $objProcessoEletronicoRN = new ProcessoEletronicoRN();

      foreach ($arrobjRelProtocoloAssuntoDTO as $objRelProtocoloAssuntoDTO) {

          $idAssunto = $objRelProtocoloAssuntoDTO->getNumIdAssunto();
          $assuntoDTO = new AssuntoDTO();
          $assuntoDTO->setNumIdAssunto($idAssunto);
          $assuntoDTO->retNumPrazoCorrente();
          $assuntoDTO->retNumPrazoIntermediario();
          $assuntoDTO->retStrStaDestinacao();
          $assuntoDTO->retStrObservacao();
          $assuntoDTO->retStrCodigoEstruturado();

          $objAssuntoRN = new AssuntoRN();
          $infoAssunto = $objAssuntoRN->consultarRN0256($assuntoDTO);

        switch ($infoAssunto->getStrStaDestinacao()) {
          case AssuntoRN::$TD_ELIMINACAO:
              $destinacao = "Eliminação";
              break;

          case AssuntoRN::$TD_GUARDA_PERMANENTE:
              $destinacao = "Guarda Permanente";
              break;
        }

          $valorInput = $objRelProtocoloAssuntoDTO->getStrDescricaoAssunto() ? 
          utf8_encode($objProcessoEletronicoRN->reduzirCampoTexto(htmlspecialchars($objRelProtocoloAssuntoDTO->getStrDescricaoAssunto(), ENT_COMPAT | ENT_HTML401 | ENT_SUBSTITUTE, 'ISO-8859-1'), 10000)) 
          : "NA";

          $arrDadosAssunto[] = [
          'chave' => 'CLASSIFICACAO_Descricao_' . $contagem,
          'valor' => $valorInput
          ];
        
          $valorInput = $infoAssunto->getStrCodigoEstruturado() ? 
          utf8_encode($infoAssunto->getStrCodigoEstruturado()) 
          : "NA";
          $arrDadosAssunto[] = [
          'chave' => 'CLASSIFICACAO_CodigoEstruturado_' . $contagem,
          'valor' => $valorInput
          ];
        
          $valorInput = $infoAssunto->getNumPrazoCorrente() ? 
          (int) $infoAssunto->getNumPrazoCorrente() 
          : "NA";
          $arrDadosAssunto[] = [
          'chave' => 'CLASSIFICACAO_PrazoCorrente_' . $contagem,
          'valor' => $valorInput
          ];
        
          $valorInput = $infoAssunto->getNumPrazoIntermediario() ? 
          (int) $infoAssunto->getNumPrazoIntermediario() 
          : "NA";
          $arrDadosAssunto[] = [
          'chave' => 'CLASSIFICACAO_PrazoIntermediario_' . $contagem,
          'valor' => $valorInput
          ];
        
          $valorInput = $destinacao ? 
          utf8_encode($destinacao) 
          : "NA";
          $arrDadosAssunto[] = [
          'chave' => 'CLASSIFICACAO_Destinacao_' . $contagem,
          'valor' => $valorInput
          ];
        
          $valorInput = $infoAssunto->getStrObservacao() ? 
          mb_convert_encoding($objProcessoEletronicoRN->reduzirCampoTexto(htmlspecialchars($infoAssunto->getStrObservacao(), ENT_COMPAT | ENT_HTML401 | ENT_SUBSTITUTE, 'ISO-8859-1'), 10000), 'UTF-8', 'ISO-8859-1')
          : "NA";
          $arrDadosAssunto[] = [
          'chave' => 'CLASSIFICACAO_Observacao_' . $contagem,
          'valor' => $valorInput
          ];

          $contagem++;
      }

        return $arrDadosAssunto;

    }catch(Exception $e){
        $mensagem = "Falha ao atribuir informações de assunto";
        throw new InfraException($mensagem, $e);
    }

  }

  public function enviarComponenteDigital($parametros)
    {
    try {

        $objParametros = $parametros->dadosDoComponenteDigital;
        $idTicketDeEnvio = $objParametros->ticketParaEnvioDeComponentesDigitais;

      $protocolo = $objParametros->protocolo;
      $hashDoComponenteDigital = $objParametros->hashDoComponenteDigital;
      $conteudo = $objParametros->conteudoDoComponenteDigital;

      $endpoint = "tickets-de-envio-de-componente/{$idTicketDeEnvio}/protocolos/componentes-a-enviar";

      $objConfiguracaoModPEN = ConfiguracaoModPEN::getInstance();
      $strLocalizacaoCertificadoDigital = $objConfiguracaoModPEN->getValor("PEN", "LocalizacaoCertificado");
      $strSenhaCertificadoDigital = $objConfiguracaoModPEN->getValor("PEN", "SenhaCertificado");

      $strBaseUri = $this->strEnderecoWebService;

      $arrheaders = [
      'Accept' => '*/*',
      ];

      $arrConfigGuzzle = [
          'base_uri' => $strBaseUri,
          'headers'  => $arrheaders,
          'timeout'  => self::WS_TIMEOUT_CONEXAO,
          'cert'     => [$strLocalizacaoCertificadoDigital, $strSenhaCertificadoDigital],
          ];

      $objInfraParametro = new InfraParametro(BancoSEI::getInstance());
      $bolSalvaLogs = $objInfraParametro->getValor('MOD_SEI_PEN_SALVA_HTTP_LOGS', false, 0);

      if ($bolSalvaLogs) {
        $arrConfigGuzzle['handler'] = $this->getStackParaLog();
      }

      $strClientGuzzle = new GuzzleHttp\Client($arrConfigGuzzle);

    
      $arrOptions = [
        'multipart' => [
            [
                'name'     => 'conteudo',
                'contents' => $conteudo,
                'filename' => 'conteudo.html',
                'headers' => ['Content-Type' => 'text/html']
            ],
            [
              'name'     => 'hashDoComponenteDigital',
              'contents' => $hashDoComponenteDigital,
              'headers' => ['Content-Type' => 'text/plain']
            ],
            [
              'name'     => 'protocolo',
              'contents' => $protocolo,
              'headers' => ['Content-Type' => 'text/plain']
            ],           
        ],
        ];
                
        $strClientGuzzle->request('PUT', $endpoint, $arrOptions);

    } catch (\Exception $e) {
        $mensagem = "Falha no envio de componentes digitais";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

    /**
     * Método responsável por realizar o envio da parte de um componente digital
     *
     * @param  $parametros
     * @return mixed
     * @throws InfraException
     */
  public function enviarParteDeComponenteDigital($parametros)
    {
    try {

        $objParametros = $parametros->dadosDaParteDeComponenteDigital;
        $idTicketDeEnvio = $objParametros->ticketParaEnvioDeComponentesDigitais;

        $protocolo = $objParametros->protocolo;
        $hashDoComponenteDigital = $objParametros->hashDoComponenteDigital;
            
        $indetificacaoDaParte = $objParametros->identificacaoDaParte;
        $parte = $indetificacaoDaParte->inicio . '-' . $indetificacaoDaParte->fim;

        $conteudo = $objParametros->conteudoDaParteDeComponenteDigital;

        $endpoint = "tickets-de-envio-de-componente/{$idTicketDeEnvio}/protocolos/componentes-a-enviar/partes/{$parte}";

        $objConfiguracaoModPEN = ConfiguracaoModPEN::getInstance();
        $strLocalizacaoCertificadoDigital = $objConfiguracaoModPEN->getValor("PEN", "LocalizacaoCertificado");
        $strSenhaCertificadoDigital = $objConfiguracaoModPEN->getValor("PEN", "SenhaCertificado");

        $strBaseUri = $this->strEnderecoWebService;

        $arrheaders = [
        'Accept' => '*/*',
        'Content-Type' => 'application/json',
        ];
        $arrConfigGuzzle = [
              'base_uri' => $strBaseUri,
              'headers'  => $arrheaders,
              'timeout'  => self::WS_TIMEOUT_CONEXAO,
              'cert'     => [$strLocalizacaoCertificadoDigital, $strSenhaCertificadoDigital],
              ];

        $objInfraParametro = new InfraParametro(BancoSEI::getInstance());
        $bolSalvaLogs = $objInfraParametro->getValor('MOD_SEI_PEN_SALVA_HTTP_LOGS', false, 0);

        if ($bolSalvaLogs) {
          $arrConfigGuzzle['handler'] = $this->getStackParaLog();
        }

        $strClientGuzzle = new GuzzleHttp\Client($arrConfigGuzzle);


        $arrOptions = [
          'multipart' => [
              [
                  'name'     => 'conteudo',
                  'contents' => $conteudo,
                  'filename' => 'arquivo_externo.html',
                  // 'headers' => ['Content-Type' => 'text/html']
              ],
              [
                'name'     => 'hashDoComponenteDigital',
                'contents' => $hashDoComponenteDigital,
                'headers' => ['Content-Type' => 'text/plain']
              ],
              [
                'name'     => 'protocolo',
                'contents' => $protocolo,
                'headers' => ['Content-Type' => 'text/plain']
              ],
          ],
        ];
                    
        $strClientGuzzle->request('PUT', $endpoint, $arrOptions);
    } catch (\Exception $e) {
        $erroResposta = json_decode($e->getResponse()->getBody()->getContents());
        $mensagem = "Falha de envio do componente digital. Erro: {$erroResposta->codigoErro} - {$erroResposta->mensagem}";
        $mensagem = mb_convert_encoding($mensagem, 'ISO-8859-1', 'UTF-8');
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

    /**
     * Método responsável por sinalizar o término do envio das partes de um componente digital
     *
     * @param  $parametros
     * @return mixed
     * @throws InfraException
     */
  public function sinalizarTerminoDeEnvioDasPartesDoComponente($parametros)
    {   
    try {
        $objParametros = $parametros->dadosDoTerminoDeEnvioDePartes;
        $idTicketDeEnvio = $objParametros->ticketParaEnvioDeComponentesDigitais;

        $arrIdentificacaoDoComponenteDigital = [
        'hashDoComponenteDigital' => $objParametros->hashDoComponenteDigital,
        'protocolo' => $objParametros->protocolo,
        ];

        $endpoint = "tickets-de-envio-de-componente/{$idTicketDeEnvio}/protocolos/componentes-a-enviar/partes/sinalizacao-termino-envio";

        return $this->post($endpoint, $arrIdentificacaoDoComponenteDigital);

    } catch (\Exception $e) {
        $mensagem = "Falha em sinalizar o término de envio das partes do componente digital";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }


  public function solicitarMetadados($parNumIdentificacaoTramite)
    {
      $endpoint = "tramites/{$parNumIdentificacaoTramite}";
    try {
        $parametros = [
        'IDT' => $parNumIdentificacaoTramite
        ];
            
        $objResultado = $this->get($endpoint, $parametros);        

        $objResultado->IDT = $parNumIdentificacaoTramite;
        $objResultado->NRE = $objResultado->nre;         

        // verificar se é um documento avulso
        if (!property_exists($objResultado, 'processo') || $objResultado->processo == null) {
            $objResultado->metadados = $objResultado;
            return $objResultado;
        }

        $multivalorado = false;
        if (count($objResultado->processo->documentos) > 1) {       
            $multivalorado = true;
        }        

        $objResultado->metadados = $objResultado;

        if ($multivalorado) {
            $objResultado->metadados->processo->documentos = (array) $objResultado->metadados->processo->documentos;
        }

        return $objResultado;

    } catch (\Exception $e) {
        $mensagem = "Falha na solicitação de metadados do processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  public function solicitarSincronizarTramite($parNumIdentificacaoTramite)
    {
      $endpoint = "sincroniza-tramite/{$parNumIdentificacaoTramite}";
    try {
        $parametros = [
        'IDT' => $parNumIdentificacaoTramite
        ];
            
        return $this->get($endpoint, $parametros);

    } catch (\Exception $e) {
        $mensagem = "Falha ao solicitar a sincronização do trâmite";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  public static function converterDataWebService($dataHoraSEI)
    {
      $resultado = '';
    if(isset($dataHoraSEI)) {
        $resultado = InfraData::getTimestamp($dataHoraSEI);
        $resultado = date(DateTime::W3C, $resultado);
    }

      return $resultado;
  }

  public static function converterDataSEI($dataHoraWebService)
    {
      $resultado = null;
    if(isset($dataHoraWebService)) {
        $resultado = strtotime($dataHoraWebService);
        $resultado = date('d/m/Y H:i:s', $resultado);
    }

      return $resultado;
  }

  public static function obterIdTarefaModulo($strIdTarefaModulo)
    {
      $objTarefaDTO = new TarefaDTO();
      $objTarefaDTO->retNumIdTarefa();
      $objTarefaDTO->setStrIdTarefaModulo($strIdTarefaModulo);

      $objTarefaRN = new TarefaRN();
      $objTarefaDTO = $objTarefaRN->consultar($objTarefaDTO);

    if($objTarefaDTO) {
        return $objTarefaDTO->getNumIdTarefa();
    }else{
        return false;
    }
  }

  public function cadastrarTramiteDeProcesso($parDblIdProcedimento, $parStrNumeroRegistro, $parNumIdentificacaoTramite, $parStrStaTipoTramite, $parDthRegistroTramite, $parNumIdRepositorioOrigem,
        $parNumIdEstruturaOrigem, $parNumIdRepositorioDestino, $parNumIdEstruturaDestino, $parObjProtocolo, $parNumTicketComponentesDigitais = null, $parObjComponentesDigitaisSolicitados = null, $bolSinProcessamentoEmBloco = false, $numIdUnidade = null
    ) {
      //  $parObjProtocolo
    if(!isset($parDblIdProcedimento) || $parDblIdProcedimento == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parDblIdProcedimento não informado.');
    }

    if(!isset($parStrNumeroRegistro)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parStrNumeroRegistro não informado.');
    }

    if(!isset($parNumIdentificacaoTramite) || $parNumIdentificacaoTramite == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parStrNumeroRegistro não informado.');
    }

    if(!isset($parStrStaTipoTramite) || !in_array($parStrStaTipoTramite, [ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO, ProcessoEletronicoRN::$STA_TIPO_TRAMITE_RECEBIMENTO])) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parStrStaTipoTramite inválio');
    }

    if(!isset($parNumIdRepositorioOrigem) || $parNumIdRepositorioOrigem == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parNumIdRepositorioOrigem não informado.');
    }

    if(!isset($parNumIdEstruturaOrigem) || $parNumIdEstruturaOrigem == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parNumIdEstruturaOrigem não informado.');
    }

    if(!isset($parNumIdRepositorioDestino) || $parNumIdRepositorioDestino == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parNumIdRepositorioDestino não informado.');
    }

    if(!isset($parNumIdEstruturaDestino) || $parNumIdEstruturaDestino == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parNumIdEstruturaDestino não informado.');
    }

    if(!isset($parObjProtocolo)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objProcesso não informado.');
    }


    $parObjProtocolo = $this->converterArrayParaObjeto($parObjProtocolo);

     
      //Monta dados do processo eletrônico
      $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
      $objProcessoEletronicoDTO->setStrNumeroRegistro($parStrNumeroRegistro);
      $objProcessoEletronicoDTO->setDblIdProcedimento($parDblIdProcedimento);
      $objProcessoEletronicoDTO->setStrStaTipoProtocolo($parObjProtocolo->staTipoProtocolo);

      //Montar dados dos procedimentos apensados
    if (isset($parObjProtocolo->processoApensado)) {
      if (!is_array($parObjProtocolo->processoApensado)) {
          $parObjProtocolo->processoApensado = [$parObjProtocolo->processoApensado];
      }

        $arrObjRelProcessoEletronicoApensadoDTO = [];
        $objRelProcessoEletronicoApensadoDTO = null;
      foreach ($parObjProtocolo->processoApensado as $objProcessoApensado) {
          $objRelProcessoEletronicoApensadoDTO = new RelProcessoEletronicoApensadoDTO();
          $objRelProcessoEletronicoApensadoDTO->setStrNumeroRegistro($parStrNumeroRegistro);
          $objRelProcessoEletronicoApensadoDTO->setDblIdProcedimentoApensado($objProcessoApensado['idProcedimentoSEI']);
          $objRelProcessoEletronicoApensadoDTO->setStrProtocolo($objProcessoApensado['protocolo']);
          $arrObjRelProcessoEletronicoApensadoDTO[] = $objRelProcessoEletronicoApensadoDTO;
      }

        $objProcessoEletronicoDTO->setArrObjRelProcessoEletronicoApensado($arrObjRelProcessoEletronicoApensadoDTO);
    }

      //Monta dados do trâmite do processo
      $objTramiteDTO = new TramiteDTO();
      $objTramiteDTO->setStrNumeroRegistro($parStrNumeroRegistro);
      $objTramiteDTO->setNumIdTramite($parNumIdentificacaoTramite);
      $objTramiteDTO->setNumTicketEnvioComponentes($parNumTicketComponentesDigitais);
      $objTramiteDTO->setDthRegistro(static::converterDataSEI($parDthRegistroTramite));
    if($bolSinProcessamentoEmBloco) {
        $objTramiteDTO->setNumIdUnidade($numIdUnidade);
    }else{
        $objTramiteDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
    }
      $objTramiteDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
      $objTramiteDTO->setNumIdRepositorioOrigem($parNumIdRepositorioOrigem);
      $objTramiteDTO->setNumIdEstruturaOrigem($parNumIdEstruturaOrigem);
      $objTramiteDTO->setNumIdRepositorioDestino($parNumIdRepositorioDestino);
      $objTramiteDTO->setNumIdEstruturaDestino($parNumIdEstruturaDestino);
      $objTramiteDTO->setStrStaTipoTramite($parStrStaTipoTramite);
      $objProcessoEletronicoDTO->setArrObjTramiteDTO([$objTramiteDTO]);

      //Monta dados dos componentes digitais
      $parObjProtocoloDesmembrado = ProcessoEletronicoRN::desmembrarProcessosAnexados($parObjProtocolo);
      $arrObjComponenteDigitalDTO = $this->montarDadosComponenteDigital($parStrNumeroRegistro, $parNumIdentificacaoTramite, $parObjProtocoloDesmembrado, $parObjComponentesDigitaisSolicitados);

      $objTramiteDTO->setArrObjComponenteDigitalDTO($arrObjComponenteDigitalDTO);
      $objProcessoEletronicoDTO = $this->cadastrarTramiteDeProcessoInterno($objProcessoEletronicoDTO);

      return $objProcessoEletronicoDTO;
  }



  protected function cadastrarTramiteDeProcessoInternoControlado(ProcessoEletronicoDTO $parObjProcessoEletronicoDTO)
    {
    if(!isset($parObjProcessoEletronicoDTO)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parObjProcessoEletronicoDTO não informado.');
    }

      $idProcedimento = $parObjProcessoEletronicoDTO->getDblIdProcedimento();

      //Registra os dados do processo eletrônico
      $objProcessoEletronicoDTOFiltro = new ProcessoEletronicoDTO();
      $objProcessoEletronicoDTOFiltro->setStrNumeroRegistro($parObjProcessoEletronicoDTO->getStrNumeroRegistro());
      $objProcessoEletronicoDTOFiltro->retStrNumeroRegistro();
      $objProcessoEletronicoDTOFiltro->retDblIdProcedimento();
      $objProcessoEletronicoDTOFiltro->retStrStaTipoProtocolo();

      $objProcessoEletronicoBD = new ProcessoEletronicoBD($this->getObjInfraIBanco());
      $objProcessoEletronicoDTO = $objProcessoEletronicoBD->consultar($objProcessoEletronicoDTOFiltro);

    if (isset($objProcessoEletronicoDTO)) {
        $this->validarAssociacaoNumeroRegistro(
            $parObjProcessoEletronicoDTO->getStrNumeroRegistro(),
            $objProcessoEletronicoDTO->getDblIdProcedimento(),
            $parObjProcessoEletronicoDTO->getDblIdProcedimento()
        );
    } else {
        $objProcessoEletronicoDTOFiltro->setDblIdProcedimento($parObjProcessoEletronicoDTO->getDblIdProcedimento());
        $objProcessoEletronicoDTOFiltro->setStrStaTipoProtocolo($parObjProcessoEletronicoDTO->getStrStaTipoProtocolo());
        $objProcessoEletronicoDTO = $objProcessoEletronicoBD->cadastrar($objProcessoEletronicoDTOFiltro);
    }

      //Registrar processos apensados
    if($parObjProcessoEletronicoDTO->isSetArrObjRelProcessoEletronicoApensado()) {
        $objRelProcessoEletronicoApensadoBD = new RelProcessoEletronicoApensadoBD($this->getObjInfraIBanco());
      foreach ($parObjProcessoEletronicoDTO->getArrObjRelProcessoEletronicoApensado() as $objRelProcessoEletronicoApensadoDTOFiltro) {
        if($objRelProcessoEletronicoApensadoBD->contar($objRelProcessoEletronicoApensadoDTOFiltro) == 0) {
          $objRelProcessoEletronicoApensadoBD->cadastrar($objRelProcessoEletronicoApensadoDTOFiltro);
        }
      }
    }

      //Registrar informações sobre o trâmite do processo
      $arrObjTramiteDTO = $parObjProcessoEletronicoDTO->getArrObjTramiteDTO();
      $parObjTramiteDTO = $arrObjTramiteDTO[0];

      $objTramiteDTO = new TramiteDTO();
      $objTramiteDTO->retNumIdTramite();
      $objTramiteDTO->setStrNumeroRegistro($parObjTramiteDTO->getStrNumeroRegistro());
      $objTramiteDTO->setNumIdTramite($parObjTramiteDTO->getNumIdTramite());

      $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
      $objTramiteDTO = $objTramiteBD->consultar($objTramiteDTO);

    if(empty($objTramiteDTO)) {
        $objTramiteDTO = $objTramiteBD->cadastrar($parObjTramiteDTO);

        // O trâmite recém-registrado pode mudar qual é o primeiro trâmite concluído do processo
        self::limparCachePrimeiroTramiteConcluido($idProcedimento);
    }

      $objProcessoEletronicoDTO->setArrObjTramiteDTO([$objTramiteDTO]);

      //Registra informações sobre o componente digital do documento
      $arrObjComponenteDigitalDTO = [];
      $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());

      $arrObjComponenteDigitalDTO = [];
    foreach ($parObjTramiteDTO->getArrObjComponenteDigitalDTO() as $objComponenteDigitalDTO) {

        //Verifica se o documento foi inserido pelo trâmite atual
      if($objComponenteDigitalDTO->getDblIdDocumento() != null) {
          $objComponenteDigitalDTO->setDblIdProcedimento($idProcedimento);
          $objComponenteDigitalDTOFiltro = new ComponenteDigitalDTO();
          $objComponenteDigitalDTOFiltro->setNumIdTramite($objComponenteDigitalDTO->getNumIdTramite());
          $objComponenteDigitalDTOFiltro->setStrNumeroRegistro($objComponenteDigitalDTO->getStrNumeroRegistro());
          $objComponenteDigitalDTOFiltro->setDblIdProcedimento($objComponenteDigitalDTO->getDblIdProcedimento());
          $objComponenteDigitalDTOFiltro->setDblIdDocumento($objComponenteDigitalDTO->getDblIdDocumento());
          $objComponenteDigitalDTOFiltro->setNumOrdem($objComponenteDigitalDTO->getNumOrdem());
          $objComponenteDigitalDTOFiltro->setNumOrdemDocumento($objComponenteDigitalDTO->getNumOrdemDocumento());

        if($objComponenteDigitalBD->contar($objComponenteDigitalDTOFiltro) == 0) {
          $objComponenteDigitalDTO->setStrTarjaLegada("N");
          $objComponenteDigitalDTO = $objComponenteDigitalBD->cadastrar($objComponenteDigitalDTO);
        }
        else {
            //Verifica se foi setado o envio
          if(!$objComponenteDigitalDTO->isSetStrSinEnviar()) {
            $objComponenteDigitalDTO->setStrSinEnviar('N');
          }
        }
          $arrObjComponenteDigitalDTO[] = $objComponenteDigitalDTO;
      }
    }

      $objTramiteDTO->setArrObjComponenteDigitalDTO($arrObjComponenteDigitalDTO);
      return $objProcessoEletronicoDTO;
  }

  public function validarAssociacaoNumeroRegistro($strNumeroRegistro, $dblIdProcedimentoExistente, $dblIdProcedimentoInformado)
    {
    if (!InfraString::isBolVazia($dblIdProcedimentoExistente) &&
        !InfraString::isBolVazia($dblIdProcedimentoInformado) &&
        (string) $dblIdProcedimentoExistente !== (string) $dblIdProcedimentoInformado) {
        throw new InfraException(
            "Módulo do Tramita: O NRE $strNumeroRegistro já está associado ao processo "
            . "$dblIdProcedimentoExistente e não pode ser associado ao processo $dblIdProcedimentoInformado."
        );
    }
  }

    /**
     * Retorna o hash do objecto do solicitarMetadadosResponse
     *
     * @param  object $objMeta tem que ser o componenteDigital->hash
     * @return string
     */
  public static function getHashFromMetaDados($objMeta)
    {
    
      $strHashConteudo = '';

    if (isset($objMeta)) {
      if(is_string($objMeta)) {
          $strHashConteudo = $objMeta;
      } else {
          $matches = [];
          $strHashConteudo = $objMeta->enc_value ?? $objMeta->conteudo;

        if (preg_match('/^<hash.*>(.*)<\/hash>$/', $strHashConteudo, $matches, PREG_OFFSET_CAPTURE)) {
            $strHashConteudo = $matches[1][0];
        }
      }
    }

      return $strHashConteudo;
  }

  public static function getHashFromMetaDadosREST($objMeta)
    {
      $strHashConteudo = '';
    if (isset($objMeta)) {
      if(is_string($objMeta)) {
        $strHashConteudo = $objMeta;
      } else {
          $strHashConteudo = $objMeta['conteudo'] ?? $objMetaconteudo;
      }
    }
      return $strHashConteudo;
  }

  private function montarDadosMaisDeUmComponenteDigital($objDocumento, $parStrNumeroRegistro, $parNumIdentificacaoTramite, $parObjProtocolo, $parObjComponentesDigitaisSolicitados)
    {
      $arrayComponentesDigitais = $objDocumento->componentesDigitais;
      $arrObjComponenteDigitalDTO = [];
      $contComponentes = 0;

    foreach ($arrayComponentesDigitais as $objComponenteDigital){

        $contComponentes++;
        $objComponenteDigitalDTO = new ComponenteDigitalDTO();
        $objComponenteDigitalDTO->setStrNumeroRegistro($parStrNumeroRegistro);
        //TODO: Error utilizar idProcedimentoSEI devido processos apensados
        $objComponenteDigitalDTO->setDblIdProcedimento($parObjProtocolo->idProcedimentoSEI);
        $objComponenteDigitalDTO->setDblIdDocumento($objDocumento->idDocumentoSEI);
        $objComponenteDigitalDTO->setNumOrdemDocumento($objDocumento->ordem);
        $objComponenteDigitalDTO->setNumOrdem($objComponenteDigital->ordem);
        $objComponenteDigitalDTO->setNumIdTramite($parNumIdentificacaoTramite);
        $objComponenteDigitalDTO->setStrProtocolo($parObjProtocolo->protocolo);

      if(isset($objDocumento->idProcedimentoAnexadoSEI)) {
          $objComponenteDigitalDTO->setDblIdProcedimentoAnexado($objDocumento->idProcedimentoAnexadoSEI);
          $objComponenteDigitalDTO->setStrProtocoloProcedimentoAnexado($objDocumento->protocoloDoProcessoAnexado);
          $objComponenteDigitalDTO->setNumOrdemDocumentoAnexado($objDocumento->ordemAjustada);
      }


        $objComponenteDigitalDTO->setStrNome($objComponenteDigital->nome);
        $strHashConteudo = static::getHashFromMetaDados($objComponenteDigital->hash);

        $objComponenteDigitalDTO->setStrHashConteudo($strHashConteudo);
        $objComponenteDigitalDTO->setStrAlgoritmoHash(self::ALGORITMO_HASH_DOCUMENTO);
        $objComponenteDigitalDTO->setStrTipoConteudo($objComponenteDigital->tipoDeConteudo);
        $objComponenteDigitalDTO->setStrMimeType($objComponenteDigital->mimeType);
        $objComponenteDigitalDTO->setStrDadosComplementares($objComponenteDigital->dadosComplementaresDoTipoDeArquivo);

        //Registrar componente digital necessita ser enviado pelo trâmite específico      //TODO: Teste $parObjComponentesDigitaisSolicitados aqui
      if(isset($parObjComponentesDigitaisSolicitados)) {
          $arrObjItensSolicitados = $parObjComponentesDigitaisSolicitados ?? [$parObjComponentesDigitaisSolicitados];
        foreach ($arrObjItensSolicitados as $objItemSolicitado) {
          if(!is_null($objItemSolicitado)) {
            if (!isset($arrayHashes)) {
              $arrayHashes = $objItemSolicitado->hashes;
            }
            if($objItemSolicitado->protocolo == $objComponenteDigitalDTO->getStrProtocolo() && in_array($strHashConteudo, $arrayHashes) && !$objDocumento->retirado) {
              $objComponenteDigitalDTO->setStrSinEnviar("S");
              unset($arrayHashes[array_search($strHashConteudo, $arrayHashes)]);
            }
          }
        }
      }

        //TODO: Avaliar dados do tamanho do documento em bytes salvo na base de dados
        $objComponenteDigitalDTO->setNumTamanho($objComponenteDigital->tamanhoEmBytes);
        $objComponenteDigitalDTO->setNumIdAnexo($objComponenteDigital->idAnexo);

        array_push($arrObjComponenteDigitalDTO, $objComponenteDigitalDTO);
    }

      return $arrObjComponenteDigitalDTO;
  }


  private function montarDadosComponenteDigital($parStrNumeroRegistro, $parNumIdentificacaoTramite, $parObjProtocolo, $parObjComponentesDigitaisSolicitados)
    {
      //Monta dados dos componentes digitais
      $arrObjComponenteDigitalDTO = [];
      $arrObjDocumento = self::obterDocumentosProtocolo($parObjProtocolo, true);
      usort($arrObjDocumento, function($a, $b) {
          return $b->ordem <=> $a->ordem;
      }); // ordena $arrObjDocumento de forma decrescente de acordo com o atributo ordem
      $arrObjComponenteDigitalDTOAux = [];
    foreach ($arrObjDocumento as $objDocumento) {
        $quantidadeDeComponentesDigitais = count($objDocumento->componentesDigitais);
      if($quantidadeDeComponentesDigitais > 1) {
        $arrObjComponenteDigitalDTOAux = self::montarDadosMaisDeUmComponenteDigital($objDocumento, $parStrNumeroRegistro, $parNumIdentificacaoTramite, $parObjProtocolo, $parObjComponentesDigitaisSolicitados);
      }else{
          $objComponenteDigitalDTO = new ComponenteDigitalDTO();
          $objComponenteDigitalDTO->setStrNumeroRegistro($parStrNumeroRegistro);
          //TODO: Error utilizar idProcedimentoSEI devido processos apensados
          $objComponenteDigitalDTO->setDblIdProcedimento($parObjProtocolo->idProcedimentoSEI);
          $objComponenteDigitalDTO->setDblIdDocumento($objDocumento->idDocumentoSEI);
          $objComponenteDigitalDTO->setNumOrdemDocumento($objDocumento->ordem);
          $objComponenteDigitalDTO->setNumOrdem(1);
          $objComponenteDigitalDTO->setNumIdTramite($parNumIdentificacaoTramite);
          $objComponenteDigitalDTO->setStrProtocolo($parObjProtocolo->protocolo);

        if(isset($objDocumento->ordemDoDocumentoReferenciado)) {
          $objComponenteDigitalDTO->setNumOrdemDocumentoReferenciado(intval($objDocumento->ordemDoDocumentoReferenciado));
        }

        if(isset($objDocumento->idProcedimentoAnexadoSEI)) {
            $objComponenteDigitalDTO->setDblIdProcedimentoAnexado($objDocumento->idProcedimentoAnexadoSEI);
            $objComponenteDigitalDTO->setStrProtocoloProcedimentoAnexado($objDocumento->protocoloDoProcessoAnexado);
            $objComponenteDigitalDTO->setNumOrdemDocumentoAnexado($objDocumento->ordemAjustada);
        }

          //Por enquanto, considera que o documento possui apenas um componente digital
        if(is_array($objDocumento->componenteDigital) && count($objDocumento->componenteDigital) != 1) {
            throw new InfraException("Erro processando componentes digitais do processo " . $parObjProtocolo->protocolo . "\n Somente é permitido o recebimento de documentos com apenas um Componente Digital.");
        }
          
          $arrComponenteDigital = is_array($objDocumento->componentesDigitais) ? $objDocumento->componentesDigitais[0] : $objDocumento->componentesDigitais;
          $objComponenteDigital = (object) $arrComponenteDigital;
          $objComponenteDigitalDTO->setStrNome(utf8_decode($objComponenteDigital->nome));

        if(isset($objDocumento->especie)) {
          if (is_array($objDocumento->especie)) {  
              $objComponenteDigitalDTO->setNumCodigoEspecie(intval($objDocumento->especie['codigo']));
              $objComponenteDigitalDTO->setStrNomeEspecieProdutor(utf8_decode($objDocumento->especie['nomeNoProdutor']));
          }
          else{
              $objComponenteDigitalDTO->setNumCodigoEspecie(intval($objDocumento->especie->codigo));
              $objComponenteDigitalDTO->setStrNomeEspecieProdutor(utf8_decode($objDocumento->especie->nomeNoProdutor));
          }
        }

          $strHashConteudo = static::getHashFromMetaDados($objComponenteDigital->hash);
          $objComponenteDigitalDTO->setStrHashConteudo($strHashConteudo);
          $objComponenteDigitalDTO->setStrAlgoritmoHash(self::ALGORITMO_HASH_DOCUMENTO);
          $objComponenteDigitalDTO->setStrTipoConteudo($objComponenteDigital->tipoDeConteudo);
          $objComponenteDigitalDTO->setStrMimeType($objComponenteDigital->mimeType);
          $objComponenteDigitalDTO->setStrDadosComplementares($objComponenteDigital->dadosComplementaresDoTipoDeArquivo);

          //Registrar componente digital necessita ser enviado pelo trâmite específico      //TODO: Teste $parObjComponentesDigitaisSolicitados aqui
        if(isset($parObjComponentesDigitaisSolicitados)) {
            $arrObjItensSolicitados = $parObjComponentesDigitaisSolicitados ?? [$parObjComponentesDigitaisSolicitados];
          foreach ($arrObjItensSolicitados as $objItemSolicitado) {
            if(!is_null($objItemSolicitado)) {
              if (!isset($arrayHashes)) {
                $arrayHashes = $objItemSolicitado->hashes;
              }
              if($objItemSolicitado->protocolo == $objComponenteDigitalDTO->getStrProtocolo() && in_array($strHashConteudo, $arrayHashes) && !$objDocumento->retirado) {
                $objComponenteDigitalDTO->setStrSinEnviar("S");
                unset($arrayHashes[array_search($strHashConteudo, $arrayHashes)]);
              }
            }
          }
        }

          //TODO: Avaliar dados do tamanho do documento em bytes salvo na base de dados
          $objComponenteDigitalDTO->setNumTamanho($objComponenteDigital->tamanhoEmBytes);

        if (isset($objComponenteDigital->idAnexo)) {
            $objComponenteDigitalDTO->setNumIdAnexo($objComponenteDigital->idAnexo);
        }

          $arrObjComponenteDigitalDTO[] = $objComponenteDigitalDTO;
      }
        $arrObjComponenteDigitalDTO = array_merge($arrObjComponenteDigitalDTOAux, $arrObjComponenteDigitalDTO);
    }

      //Chamada recursiva sobre os documentos dos processos apensados
    if(isset($parObjProtocolo->processoApensado) && count($parObjProtocolo->processoApensado)) {
      foreach ($parObjProtocolo->processoApensado as $objProcessoApensado) {
          $arrObj = $this->montarDadosComponenteDigital($parStrNumeroRegistro, $parNumIdentificacaoTramite, $objProcessoApensado, $parObjComponentesDigitaisSolicitados);
          $arrObjComponenteDigitalDTO = array_merge($arrObjComponenteDigitalDTO, $arrObj);
      }
    }
      return $arrObjComponenteDigitalDTO;
  }



  public function receberComponenteDigital($parNumIdentificacaoTramite, $parStrHashComponenteDigital, $parStrProtocolo, $parObjParteComponente = null)
    {
      $endpoint = "tramites/{$parNumIdentificacaoTramite}/protocolos/componentes-digitais";
    try {   
        $identificacaoDoComponenteDigital = [
        'hashDoComponenteDigital' => $parStrHashComponenteDigital,
        'protocolo' => $parStrProtocolo,
        ];

        // Se for passado o parametro $parObjParteComponente retorna apenas parte especifica do componente digital
        if (!is_null($parObjParteComponente)) {
            $parte = $parObjParteComponente->inicio . '-' . $parObjParteComponente->fim;
            $endpoint = "tramites/{$parNumIdentificacaoTramite}/protocolos/componentes-digitais/partes/{$parte}";
        }

        $strComponenteDigitalBase64 = $this->post($endpoint, $identificacaoDoComponenteDigital);

        $objResultado = new stdClass();
        $objResultado->conteudoDoComponenteDigital = new stdClass();
        $objResultado->conteudoDoComponenteDigital = base64_decode($strComponenteDigitalBase64);

        return $objResultado;

    } catch (\Exception $e) {
      $mensagem = "Módulo do Tramita: Falha no recebimento do componente digital";
      $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
      throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  /**
   * Consulta trâmites de processo
   *
   * @param  null|integer $parNumIdTramite
   * @param  null|string  $parNumeroRegistro
   * @param  null|integer $parNumeroUnidadeRemetente
   * @param  null|integer $parNumeroUnidadeDestino 
   * @param  null|string  $parProtocolo
   * @param  null|integer $parNumeroRepositorioEstruturas
   * @param  null|string  $situacaoAtual
   * @param  null|integer $limit
   * @return null|array   Array de objetos TramiteDTO
   * @throws InfraException
   */
  public function consultarTramites($parNumIdTramite = null, $parNumeroRegistro = null, $parNumeroUnidadeRemetente = null, $parNumeroUnidadeDestino = null, $parProtocolo = null, $parNumeroRepositorioEstruturas = null, $situacaoAtual = null, $limit = null)
    {
      $endpoint = 'tramites';
    try
      {
        $arrObjTramite = [];
        $parametros = [
        'IDT' => $parNumIdTramite
        ];

        if(!is_null($parNumeroRegistro)) {
            $parametros['NRE'] = $parNumeroRegistro;
        }

        if(!is_null($parNumeroUnidadeRemetente) && !is_null($parNumeroRepositorioEstruturas)) {
            $parametros['remetente']['identificacaoDoRepositorioDeEstruturas'] = $parNumeroRepositorioEstruturas;
            $parametros['remetente']['numeroDeIdentificacaoDaEstrutura'] = $parNumeroUnidadeRemetente;
        }

        if(!is_null($parNumeroUnidadeDestino) && !is_null($parNumeroRepositorioEstruturas)) {
            $parametros['destinatario']['identificacaoDoRepositorioDeEstruturas'] = $parNumeroRepositorioEstruturas;
            $parametros['destinatario']['numeroDeIdentificacaoDaEstrutura'] = $parNumeroUnidadeDestino;
        }

        if (!is_null($parProtocolo)) {
            $parametros['protocolo'] = $parProtocolo;
        }

        if (!is_null($situacaoAtual)) {
            $parametros['situacaoAtual'] = $situacaoAtual;
        }

        if (!is_null($limit)) {
            $parametros['quantidadeDeRegistros'] = $limit;
        }

        $arrResultado = $this->get($endpoint, $parametros);

        if (isset($arrResultado->tramites) && !empty($arrResultado->tramites[0])) {

            $itensHistorico = [];
          foreach ($arrResultado->tramites[0]->mudancasDeSituacao as $mudancaDeSituacao) {
              $itensHistorico['operacao'][] = $mudancaDeSituacao;
          }

            $arrResultado->tramites[0] = array_filter(
              get_object_vars($arrResultado->tramites[0]), function ($value) {
                    return !is_null($value);
              }
            );

            $arrObjTramite[] = $this->converterArrayParaObjeto($arrResultado->tramites[0]);
            $arrObjTramite[0]->itensHistorico = (object) $itensHistorico;

        }

        return $arrObjTramite;

    } catch (\Exception $e) {
        $mensagem = "Falha na consulta de trâmites de processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  /**
   * Consulta trâmites de processo
   *
   * @param  null|integer $parNumIdTramite
   * @param  null|string  $parNumeroRegistro
   * @param  null|integer $parNumeroUnidadeRemetente
   * @param  null|integer $parNumeroUnidadeDestino 
   * @param  null|string  $parProtocolo
   * @param  null|integer $parNumeroRepositorioEstruturas
   * @param  null|string  $situacaoAtual
   * @param  null|integer $limit
   * @return null|array   Array de objetos TramiteDTO
   * @throws InfraException
   */
  public function consultarTramitesTodos($parNumIdTramite = null, $parNumeroRegistro = null, $parNumeroUnidadeRemetente = null, $parNumeroUnidadeDestino = null, $parProtocolo = null, $parNumeroRepositorioEstruturas = null, $situacaoAtual = null, $limit = null)
    {
      $endpoint = 'tramites';
    try
      {
        $arrObjTramite = [];
        $parametros = [
        'IDT' => $parNumIdTramite
        ];

        if(!is_null($parNumeroRegistro)) {
            $parametros['NRE'] = $parNumeroRegistro;
        }

        if(!is_null($parNumeroUnidadeRemetente) && !is_null($parNumeroRepositorioEstruturas)) {
            $parametros['remetente']['identificacaoDoRepositorioDeEstruturas'] = $parNumeroRepositorioEstruturas;
            $parametros['remetente']['numeroDeIdentificacaoDaEstrutura'] = $parNumeroUnidadeRemetente;
        }

        if(!is_null($parNumeroUnidadeDestino) && !is_null($parNumeroRepositorioEstruturas)) {
            $parametros['destinatario']['identificacaoDoRepositorioDeEstruturas'] = $parNumeroRepositorioEstruturas;
            $parametros['destinatario']['numeroDeIdentificacaoDaEstrutura'] = $parNumeroUnidadeDestino;
        }

        if (!is_null($parProtocolo)) {
            $parametros['protocolo'] = $parProtocolo;
        }

        if (!is_null($situacaoAtual)) {
            $parametros['situacaoAtual'] = $situacaoAtual;
        }

        if (!is_null($limit)) {
            $parametros['quantidadeDeRegistros'] = $limit;
        }

        $arrResultado = $this->get($endpoint, $parametros);

        if (isset($arrResultado->tramites) && $arrResultado->totalDeRegistros > 0) {

          foreach ($arrResultado->tramites as $key => $tramite) {
            $itensHistorico = [];
            foreach ($tramite->mudancasDeSituacao as $mudancaDeSituacao) {
              $itensHistorico['operacao'][] = $mudancaDeSituacao;
            }

            $arrResultado->tramites[$key] = array_filter(
              get_object_vars($arrResultado->tramites[$key]),
              function ($value) {
                return !is_null($value);
              }
            );

            $arrObjTramite[] = $this->converterArrayParaObjeto($arrResultado->tramites[$key]);
            $arrObjTramite[$key]->itensHistorico = (object) $itensHistorico;
          }

        }

        return $arrObjTramite;

    } catch (\Exception $e) {
        $mensagem = "Falha na consulta de trâmites de processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  /**
   * Situações do Tramita GOV.BR que indicam trâmite de processo ainda em andamento, ou seja,
   * cuja sincronização entre remetente e destinatário ainda não foi concluída
   *
   * A situação 1 (Iniciado) representa um envio interrompido antes da transferência dos componentes
   * digitais. O envio interrompido para a unidade de destino é cancelado pelo próprio módulo antes
   * do novo envio (ExpedirProcedimentoRN::cancelarTramitesInterrompidos) e, por isso, é desconsiderado
   * em consultarTramiteEmAndamento() quando o destino é informado.
   *
   * @return array Códigos de situação de trâmite ainda não concluído
   */
  public static function listarSituacoesTramiteEmAndamento()
    {
      // Situacoes 0 e 1: tramite criado no Tramita GOV.BR (NRE ja gerado) cujo envio dos componentes digitais
      // nao foi concluido. Um novo envio nesse estado gera outro NRE para o mesmo processo e destino.
      // Excecao: o envio interrompido (situacao 1) para a unidade de destino, que o proprio envio cancela.
      return [
        self::$STA_SITUACAO_TRAMITE_NAO_INICIADO,
        self::$STA_SITUACAO_TRAMITE_INICIADO,
        self::$STA_SITUACAO_TRAMITE_COMPONENTES_ENVIADOS_REMETENTE,
        self::$STA_SITUACAO_TRAMITE_METADADOS_RECEBIDO_DESTINATARIO,
        self::$STA_SITUACAO_TRAMITE_COMPONENTES_RECEBIDOS_DESTINATARIO,
        self::$STA_SITUACAO_TRAMITE_RECIBO_ENVIADO_DESTINATARIO,
      ];
  }

  /**
   * Recupera o último trâmite do processo cuja sincronização ainda não foi concluída no Tramita GOV.BR
   *
   * Um novo envio realizado antes da conclusão do trâmite anterior é rejeitado pelo Tramita GOV.BR com
   * mensagens que não representam a causa real do impedimento, como a inconsistência de hash de
   * componentes digitais (erro 0047), levando o usuário a interpretar o comportamento como um erro
   * nos documentos do processo.
   *
   * @param  string $parStrProtocoloFormatado Número do processo a ser consultado
   * @param  array  $parArrNumeroRegistro NREs ja utilizados pelo processo, tambem consultados no Tramita GOV.BR
   * @param  int|null $parNumIdUnidadeDestino Unidade de destino do novo envio. Quando informada, so conta o tramite
   *                                          que envolve essa unidade, como destinataria ou remetente (devolucao)
   * @param  int|null $parNumIdRepositorioDestino Repositorio de estruturas da unidade de destino. Com o destino informado,
   *                                            o envio interrompido (situacao 1) para ele nao conta: o envio o cancela
   *                                            (ExpedirProcedimentoRN::cancelarTramitesInterrompidos)
   * @param  array    $parArrNumIdEstruturaLocal Estruturas mapeadas para unidades deste SEI. Quando informadas, o tramite
   *                                             em situacao 5 remetido por uma delas nao conta: o destinatario ja recebeu
   *                                             tudo e so falta este proprio orgao processar o recibo
   * @param  int|null $parNumIdRepositorioLocal Repositorio de estruturas deste SEI (nao comparado se vazio)
   * @return object|null Dados do trâmite em andamento ou null caso a sincronização anterior esteja concluída
   */
  public function consultarTramiteEmAndamento($parStrProtocoloFormatado, $parArrNumeroRegistro = [], $parNumIdUnidadeDestino = null, $parNumIdRepositorioDestino = null, $parArrNumIdEstruturaLocal = [], $parNumIdRepositorioLocal = null)
    {
    if(InfraString::isBolVazia($parStrProtocoloFormatado)) {
      return null;
    }

      // O Tramita GOV.BR bloqueia o novo envio pelo NRE (erro 0044) e nao pelo numero do processo. Os tramites
      // de sincronizacao, alem disso, nem sempre retornam na busca pelo protocolo. Por isso a consulta tambem e
      // feita por cada NRE ja utilizado pelo processo.
      // A busca e filtrada por situacao para que o tramite em andamento nao fique fora da pagina retornada pelo
      // Tramita GOV.BR em processos com muitos tramites (sincronizacoes sucessivas acumulam tramites no mesmo NRE).
      $arrNumeroRegistro = array_values(array_unique(array_filter(array_map('strval', (array) $parArrNumeroRegistro), function ($strNumeroRegistro) {
          return !InfraString::isBolVazia($strNumeroRegistro);
      })));

    try {
        $arrObjTramite = [];
      foreach (self::listarSituacoesTramiteEmAndamento() as $numSituacao) {
          $arrObjTramite = array_merge($arrObjTramite, $this->consultarTramitesTodos(null, null, null, null, $parStrProtocoloFormatado, null, $numSituacao));

        foreach ($arrNumeroRegistro as $strNumeroRegistro) {
            $arrObjTramite = array_merge($arrObjTramite, $this->consultarTramitesTodos(null, $strNumeroRegistro, null, null, null, null, $numSituacao));
        }
      }
    } catch (\Exception $e) {
        //A indisponibilidade da consulta não pode impedir o envio, que possui seu próprio tratamento de falhas
        $strMensagem = sprintf(
            'Falha na consulta de trâmites em andamento do processo %s. Detalhes: %s',
            $parStrProtocoloFormatado,
            $e->getMessage()
        );
        LogSEI::getInstance()->gravar($strMensagem, InfraLog::$ERRO);
        return null;
    }

      $objUltimoTramite = null;
      $arrSituacoesEmAndamento = self::listarSituacoesTramiteEmAndamento();
    foreach ($arrObjTramite as $objTramite) {
      if(!isset($objTramite->IDT) || !isset($objTramite->situacaoAtual)) {
        continue;
      }

      if(!in_array(intval($objTramite->situacaoAtual), $arrSituacoesEmAndamento, true)) {
        continue;
      }

      // Tramite com outro orgao/unidade (processo enviado a varios destinos, cada um com o seu NRE) nao impede
      // o envio para esta unidade
      if(!InfraString::isBolVazia($parNumIdUnidadeDestino)
          && !$this->isTramiteEnvolvendoUnidade($objTramite, $parNumIdUnidadeDestino, $parNumIdRepositorioDestino)) {
        continue;
      }

      // Tramite remetido por este orgao com o recibo de conclusao ja enviado pelo destinatario (situacao 5) nao impede
      // o novo envio: o destinatario ja recebeu todos os componentes e falta apenas o processamento local do recibo
      // pelo agendamento (ReceberReciboTramiteRN). Esse estado nao bloqueia o novo envio no Tramita GOV.BR.
      if(intval($objTramite->situacaoAtual) == self::$STA_SITUACAO_TRAMITE_RECIBO_ENVIADO_DESTINATARIO
          && $this->isTramiteRemetidoPorEstruturas($objTramite, $parArrNumIdEstruturaLocal, $parNumIdRepositorioLocal)) {
        continue;
      }

      // Envio interrompido (situacao 1) para a unidade de destino nao impede o novo envio: o envio o cancela
      if(intval($objTramite->situacaoAtual) == self::$STA_SITUACAO_TRAMITE_INICIADO
          && !InfraString::isBolVazia($parNumIdUnidadeDestino)
          && $this->isTramiteParaUnidade($objTramite, $parNumIdUnidadeDestino, $parNumIdRepositorioDestino)) {
        continue;
      }

      if(is_null($objUltimoTramite) || intval($objTramite->IDT) > intval($objUltimoTramite->IDT)) {
          $objUltimoTramite = $objTramite;
      }
    }

      return $objUltimoTramite;
  }

  /**
   * Indica se o remetente do tramite e uma das estruturas informadas (e, se informado, do repositorio de estruturas)
   *
   * @param  object   $parObjTramite Tramite retornado pelo Tramita GOV.BR
   * @param  array    $parArrNumIdEstrutura Numeros de identificacao das estruturas
   * @param  int|null $parNumIdRepositorio Repositorio de estruturas (nao comparado se vazio)
   * @return bool
   */
  protected function isTramiteRemetidoPorEstruturas($parObjTramite, $parArrNumIdEstrutura, $parNumIdRepositorio = null)
    {
      $objRemetente = $parObjTramite->remetente ?? null;
    if (empty($parArrNumIdEstrutura) || !is_object($objRemetente) || !isset($objRemetente->numeroDeIdentificacaoDaEstrutura)) {
        return false;
    }

      $arrNumIdEstrutura = array_map('strval', array_filter((array) $parArrNumIdEstrutura, function ($numIdEstrutura) {
          return !InfraString::isBolVazia($numIdEstrutura);
      }));

      return in_array((string) $objRemetente->numeroDeIdentificacaoDaEstrutura, $arrNumIdEstrutura, true)
        && (InfraString::isBolVazia($parNumIdRepositorio)
            || (string) ($objRemetente->identificacaoDoRepositorioDeEstruturas ?? '') === (string) $parNumIdRepositorio);
  }

  /**
   * Indica se a unidade participa do tramite, como destinataria ou como remetente
   *
   * O envio e a devolucao entre dois orgaos usam o mesmo NRE. Por isso, para o novo envio a uma unidade, conta
   * tanto o tramite enviado a ela quanto o recebido dela (sincronizacao ainda nao concluida antes da devolucao).
   *
   * @param  object   $parObjTramite Tramite retornado pelo Tramita GOV.BR
   * @param  int      $parNumIdUnidade Numero de identificacao da estrutura da unidade
   * @param  int|null $parNumIdRepositorio Repositorio de estruturas da unidade (nao comparado se vazio)
   * @return bool
   */
  protected function isTramiteEnvolvendoUnidade($parObjTramite, $parNumIdUnidade, $parNumIdRepositorio = null)
    {
    foreach (['destinatario', 'remetente'] as $strParticipante) {
        $objParticipante = $parObjTramite->$strParticipante ?? null;
      if (!is_object($objParticipante) || !isset($objParticipante->numeroDeIdentificacaoDaEstrutura)) {
        continue;
      }

      if ((string) $objParticipante->numeroDeIdentificacaoDaEstrutura === (string) $parNumIdUnidade
          && (InfraString::isBolVazia($parNumIdRepositorio)
              || (string) ($objParticipante->identificacaoDoRepositorioDeEstruturas ?? '') === (string) $parNumIdRepositorio)) {
        return true;
      }
    }

      return false;
  }

  /**
   * Indica se a unidade e a destinataria do tramite (e, se informado, o repositorio de estruturas)
   *
   * @param  object   $parObjTramite Tramite retornado pelo Tramita GOV.BR
   * @param  int      $parNumIdUnidade Numero de identificacao da estrutura da unidade
   * @param  int|null $parNumIdRepositorio Repositorio de estruturas da unidade (nao comparado se vazio)
   * @return bool
   */
  protected function isTramiteParaUnidade($parObjTramite, $parNumIdUnidade, $parNumIdRepositorio = null)
    {
      $objDestinatario = $parObjTramite->destinatario ?? null;
    if (!is_object($objDestinatario) || !isset($objDestinatario->numeroDeIdentificacaoDaEstrutura)) {
        return false;
    }

      return (string) $objDestinatario->numeroDeIdentificacaoDaEstrutura === (string) $parNumIdUnidade
        && (InfraString::isBolVazia($parNumIdRepositorio)
            || (string) ($objDestinatario->identificacaoDoRepositorioDeEstruturas ?? '') === (string) $parNumIdRepositorio);
  }

  /**
   * Envios interrompidos (situacao 1) do processo, de unidades de origem para uma unidade de destino
   *
   * Consulta pelo numero do processo e por cada NRE informado, pois os tramites nem sempre retornam na busca pelo
   * protocolo.
   *
   * @param  string $parStrProtocoloFormatado Numero do processo
   * @param  array  $parArrNumeroRegistro NREs do processo
   * @param  array  $parArrNumIdUnidadeOrigem Estruturas aceitas como remetente (unidades do orgao)
   * @param  int    $parNumIdRepositorioOrigem Repositorio de estruturas do remetente
   * @param  int    $parNumIdUnidadeDestino Estrutura da unidade destinataria
   * @param  int    $parNumIdRepositorioDestino Repositorio de estruturas da unidade destinataria
   * @return array Tramites na situacao 1, sem repeticao
   */
  public function listarTramitesInterrompidos($parStrProtocoloFormatado, $parArrNumeroRegistro, $parArrNumIdUnidadeOrigem, $parNumIdRepositorioOrigem, $parNumIdUnidadeDestino, $parNumIdRepositorioDestino)
    {
      $arrObjTramite = $this->consultarTramitesTodos(null, null, null, null, $parStrProtocoloFormatado, null, self::$STA_SITUACAO_TRAMITE_INICIADO);
    foreach (array_unique(array_filter(array_map('strval', (array) $parArrNumeroRegistro))) as $strNumeroRegistro) {
        $arrObjTramite = array_merge($arrObjTramite, $this->consultarTramitesTodos(null, $strNumeroRegistro, null, null, null, null, self::$STA_SITUACAO_TRAMITE_INICIADO));
    }

      $arrNumIdUnidadeOrigem = array_map('strval', (array) $parArrNumIdUnidadeOrigem);
      $arrObjInterrompido = [];
    foreach ($arrObjTramite as $objTramite) {
      if (!isset($objTramite->IDT) || intval($objTramite->situacaoAtual ?? -1) != self::$STA_SITUACAO_TRAMITE_INICIADO) {
        continue;
      }

        $objRemetente = $objTramite->remetente ?? null;
        $bolRemetente = is_object($objRemetente)
          && in_array((string) ($objRemetente->numeroDeIdentificacaoDaEstrutura ?? ''), $arrNumIdUnidadeOrigem, true)
          && (string) ($objRemetente->identificacaoDoRepositorioDeEstruturas ?? '') === (string) $parNumIdRepositorioOrigem;

      if ($bolRemetente && $this->isTramiteParaUnidade($objTramite, $parNumIdUnidadeDestino, $parNumIdRepositorioDestino)) {
          $arrObjInterrompido[(string) $objTramite->IDT] = $objTramite;
      }
    }

      return array_values($arrObjInterrompido);
  }

  /**
   * Tramite de maior IDT da lista (o mais recente), independente da ordem devolvida pelo Tramita GOV.BR
   *
   * @param  array $parArrObjTramite Tramites retornados pelo Tramita GOV.BR
   * @return object|null
   */
  public static function obterTramiteMaisRecente($parArrObjTramite)
    {
      $objMaisRecente = null;
    foreach ((array) $parArrObjTramite as $objTramite) {
      if (isset($objTramite->IDT) && (is_null($objMaisRecente) || intval($objTramite->IDT) > intval($objMaisRecente->IDT))) {
          $objMaisRecente = $objTramite;
      }
    }
      return $objMaisRecente;
  }

  protected function listarNumerosRegistroProcedimentoConectado($parDblIdProcedimento)
    {
      $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
      $objProcessoEletronicoDTO->setDblIdProcedimento($parDblIdProcedimento);
      $objProcessoEletronicoDTO->retStrNumeroRegistro();

      $objProcessoEletronicoBD = new ProcessoEletronicoBD($this->getObjInfraIBanco());
      return InfraArray::converterArrInfraDTO($objProcessoEletronicoBD->listar($objProcessoEletronicoDTO), 'NumeroRegistro');
  }

  public function consultarTramitesProtocolo($parProtocoloFormatado)
    {
      $arrObjTramite = [];
    try
      {
        $parametros = [
        'protocolo' => $parProtocoloFormatado
        ];

        $arrResultado = $this->consultarTramites(null, null, null, null, $parametros['protocolo']);

        if (isset($arrResultado)) {
            $arrObjTramite = $arrResultado;
        }

        return $arrObjTramite;
    } catch (\Exception $e) {
        $mensagem = "Falha na consulta de trâmites de processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  public function cienciaRecusa($parNumIdTramite)
    {
      $endpoint = "tramites/{$parNumIdTramite}/ciencia";
    try
      {
        $parametros = [
        'IDT' => $parNumIdTramite
        ];
        return $this->get($endpoint, $parametros);

    } catch (\Exception $e) {
        $mensagem = "Falha no registro de ciência da recusa de trâmite";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

      /**
       * Retorna o estado atual do procedimento no api-pen
       *
       * @param  integer $dblIdProcedimento
       * @param  integer $numIdRepositorio
       * @param  integer $numIdEstrutura
       * @return integer
       */
  public function consultarEstadoProcedimento($strProtocoloFormatado = '', $numIdRepositorio = null, $numIdEstrutura = null)
    {
      $objBD = new GenericoBD($this->inicializarObjInfraIBanco());

      $objProtocoloDTO = new ProtocoloDTO();
      $objProtocoloDTO->setStrProtocoloFormatado($strProtocoloFormatado);
      $objProtocoloDTO->setNumMaxRegistrosRetorno(1);
      $objProtocoloDTO->retDblIdProtocolo();
      $objProtocoloDTO->retStrProtocoloFormatado();
      $objProtocoloDTO->retStrStaEstado();

      $objProtocoloDTO = $objBD->consultar($objProtocoloDTO);

    if (empty($objProtocoloDTO)) {
        throw new InfraException(mb_convert_encoding(sprintf('Nenhum procedimento foi encontrado com o id %s', $strProtocoloFormatado), 'UTF-8', 'ISO-8859-1'));
    }

    if ($objProtocoloDTO->getStrStaEstado() != ProtocoloRn::$TE_PROCEDIMENTO_BLOQUEADO) {
        throw new InfraException(mb_convert_encoding('O processo não esta com o estado com "Em Processamento" ou "Bloqueado"', 'UTF-8', 'ISO-8859-1'));
    }

      $objTramiteDTO = new TramiteDTO();
      $objTramiteDTO->setNumIdProcedimento($objProtocoloDTO->getDblIdProtocolo());
      $objTramiteDTO->setOrd('Registro', InfraDTO::$TIPO_ORDENACAO_DESC);
      $objTramiteDTO->setNumMaxRegistrosRetorno(1);
      $objTramiteDTO->retNumIdTramite();

      $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
      $arrObjTramiteDTO = $objTramiteBD->listar($objTramiteDTO);

    if(!$arrObjTramiteDTO) {
        throw new InfraException('Módulo do Tramita: Trâmite não encontrado');
    }

      $objTramiteDTO = $arrObjTramiteDTO[0];

      $arrResultado = $this->consultarTramites($objTramiteDTO->getNumIdTramite());

    if (empty($arrResultado) || !isset($arrResultado)) {
        throw new InfraException(mb_convert_encoding(sprintf('Nenhum tramite foi encontrado para o procedimento %s', $strProtocoloFormatado), 'UTF-8', 'ISO-8859-1'));
    }


      $arrObjTramite = (array) $arrResultado;
      $objTramite = array_pop($arrObjTramite);


    if (empty($numIdRepositorio)) {
        $objPenParametroRN = new PenParametroRN();
        $numIdRepositorio = $objPenParametroRN->getParametro('PEN_ID_REPOSITORIO_ORIGEM');
    }

    if (empty($numIdEstrutura)) {
        $objPenUnidadeDTO = new PenUnidadeDTO();
        $objPenUnidadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
        $objPenUnidadeDTO->retNumIdUnidadeRH();
        $objPenUnidadeDTO = $objBD->consultar($objPenUnidadeDTO);

      if (empty($objPenUnidadeDTO)) {
          throw new InfraException(mb_convert_encoding('Número da Unidade RH não foi encontrado', 'UTF-8', 'ISO-8859-1'));
      }

        $numIdEstrutura = $objPenUnidadeDTO->getNumIdUnidadeRH();
    }

    if ($objTramite->remetente->numeroDeIdentificacaoDaEstrutura != $numIdEstrutura 
          || $objTramite->remetente->identificacaoDoRepositorioDeEstruturas != $numIdRepositorio
      ) {
        throw new InfraException(mb_convert_encoding('O último trâmite desse processo não pertence a esse órgão', 'UTF-8', 'ISO-8859-1'));
    }

    switch ($objTramite->situacaoAtual) {
      case static::$STA_SITUACAO_TRAMITE_RECIBO_ENVIADO_DESTINATARIO:
          $objReceberReciboTramiteRN = new ReceberReciboTramiteRN();
          $objReceberReciboTramiteRN->receberReciboDeTramite($objTramite->IDT);
          break;

      case static::$STA_SITUACAO_TRAMITE_RECIBO_RECEBIDO_REMETENTE:
          throw new InfraException(mb_convert_encoding('O trâmite externo deste processo já foi concluído', 'UTF-8', 'ISO-8859-1'));

      default:
          $objAtividadeDTO = new AtividadeDTO();
          $objAtividadeDTO->setDblIdProtocolo($objProtocoloDTO->getDblIdProtocolo());
          $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
          $objAtividadeDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
          $objAtividadeDTO->setNumIdTarefa(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_ABORTADO);
          $objAtividadeDTO->setArrObjAtributoAndamentoDTO([]);

          $objAtividadeRN = new AtividadeRN();
          $objAtividadeRN->gerarInternaRN0727($objAtividadeDTO);

          $objProtocoloDTO->setStrStaEstado(ProtocoloRN::$TE_NORMAL);
          $objBD->alterar($objProtocoloDTO);

        if($objTramite->situacaoAtual == static::$STA_SITUACAO_TRAMITE_COMPONENTES_RECEBIDOS_DESTINATARIO && $objTramite->situacaoAtual == static::$STA_SITUACAO_TRAMITE_METADADOS_RECEBIDO_DESTINATARIO) {
            $this->cancelarTramite($objTramite->IDT);
        }

          return PenConsoleRN::format(sprintf('Processo %s foi atualizado com sucesso', $objProtocoloDTO->getStrProtocoloFormatado()), 'blue');
    }
  }

  public function enviarReciboDeTramite($parNumIdTramite, $parDthRecebimento, $parStrReciboTramite)
    {
      $endpoint = "tramites/{$parNumIdTramite}/recibo";
    try
      {
        $strHashAssinatura = null;
        $objPrivatekey = openssl_pkey_get_private("file://".$this->strLocalCert, $this->strLocalCertPassword);

      if ($objPrivatekey === false) {
        throw new InfraException("Módulo do Tramita: Erro ao obter chave privada do certificado digital.");
      }

        openssl_sign($parStrReciboTramite, $strHashAssinatura, $objPrivatekey, 'sha256');
        $strHashDaAssinaturaBase64 = base64_encode($strHashAssinatura);

        $envioDeReciboDeTramite = [
        'dataDeRecebimento' => $parDthRecebimento,
        'hashDaAssinatura' => $strHashDaAssinaturaBase64,
        ];

        $this->post($endpoint, $envioDeReciboDeTramite);

        return $strHashDaAssinaturaBase64;

    } catch (\Exception $e) {
        $mensagem = "Falha no envio de recibo de trâmite de processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    } finally {
      if(isset($objPrivatekey)) {
          openssl_free_key($objPrivatekey);
      }
    }
  }

  public function receberReciboDeTramite($parNumIdTramite)
    {
      $endpoint = "tramites/{$parNumIdTramite}/recibo";
    try{
        $parametros = [
        'IDT' => $parNumIdTramite
        ];

        $arrResultado = $this->get($endpoint, $parametros);
        $arrResultado->recibo->hashDoComponenteDigital= $arrResultado->recibo->hashesDosComponentesDigitais[0];

        return $this->converterArrayParaObjeto($arrResultado);

    } catch (\Exception $e) {
        $mensagem = "Falha no recebimento de recibo de trâmite. ". $this->tratarFalhaWebService($e);
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

    /**
     * Retorna um objeto DTO do recibo de envio do processo ao barramento
     *
     * @param  int $parNumIdTramite
     * @return ReciboTramiteEnviadoDTO
     */
  public function receberReciboDeEnvio($parNumIdTramite)
    {
      $endpoint = "tramites/{$parNumIdTramite}/recibo-de-envio";
    try{
        $parametros = [
        'IDT' => $parNumIdTramite
        ];

        $arrResultado = $this->get($endpoint, $parametros);
        $arrResultado->reciboDeEnvio->hashDoComponenteDigital = $arrResultado->reciboDeEnvio->hashesDosComponentesDigitais[0];

        return $this->converterArrayParaObjeto($arrResultado);
    }
    catch (\Exception $e) {
        $mensagem = "Falha no recebimento de recibo de trâmite de envio. " . $this->tratarFalhaWebService($e);
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public function converterOperacaoDTO($objOperacaoPEN)
    {
    if(!isset($objOperacaoPEN)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objOperacaoPEN não informado.');
    }

      $objOperacaoDTO = new OperacaoDTO();
      $objOperacaoDTO->setStrCodigo(mb_convert_encoding($objOperacaoPEN->codigo, 'ISO-8859-1', 'UTF-8'));
      $objOperacaoDTO->setStrComplemento(mb_convert_encoding($objOperacaoPEN->complemento, 'ISO-8859-1', 'UTF-8'));
      $objOperacaoDTO->setDthOperacao(static::converterDataSEI($objOperacaoPEN->dataHora));

      $strIdPessoa =  ($objOperacaoPEN->pessoa->numeroDeIdentificacao) ?: null;
      $objOperacaoDTO->setStrIdentificacaoPessoaOrigem(mb_convert_encoding($strIdPessoa, 'ISO-8859-1', 'UTF-8'));

      $strNomePessoa =  ($objOperacaoPEN->pessoa->nome) ?: null;
      $objOperacaoDTO->setStrNomePessoaOrigem(mb_convert_encoding($strNomePessoa, 'ISO-8859-1', 'UTF-8'));

    switch ($objOperacaoPEN->codigo) {
      case "01":
      default:
          $objOperacaoDTO->setStrNome("Registro");
          break;
      case "02":
          $objOperacaoDTO->setStrNome("Envio de documento avulso/processo");
          break;
      case "03":
          $objOperacaoDTO->setStrNome("Cancelamento/exclusão ou envio de documento");
          break;
      case "04":
          $objOperacaoDTO->setStrNome("Recebimento de documento");
          break;
      case "05":
          $objOperacaoDTO->setStrNome("Autuação");
          break;
      case "06":
          $objOperacaoDTO->setStrNome("Juntada por anexação");
          break;
      case "07":
          $objOperacaoDTO->setStrNome("Juntada por apensação");
          break;
      case "08":
          $objOperacaoDTO->setStrNome("Desapensação");
          break;
      case "09":
          $objOperacaoDTO->setStrNome("Arquivamento");
          break;
      case "10":
          $objOperacaoDTO->setStrNome("Arquivamento no Arquivo Nacional");
          break;
      case "11":
          $objOperacaoDTO->setStrNome("Eliminação");
          break;
      case "12":
          $objOperacaoDTO->setStrNome("Sinistro");
          break;
      case "13":
          $objOperacaoDTO->setStrNome("Reconstituição de processo");
          break;
      case "14":
          $objOperacaoDTO->setStrNome("Desarquivamento");
          break;
      case "15":
          $objOperacaoDTO->setStrNome("Desmembramento");
          break;
      case "16":
          $objOperacaoDTO->setStrNome("Desentranhamento");
          break;
      case "17":
          $objOperacaoDTO->setStrNome("Encerramento/abertura de volume no processo");
          break;
      case "18":
          $objOperacaoDTO->setStrNome("Registro de extravio");
          break;
    }

      return $objOperacaoDTO;
  }

  public function obterCodigoOperacaoPENMapeado($numIdTarefa)
    {
      $strCodigoOperacao = self::$OP_OPERACAO_REGISTRO;
    if(isset($numIdTarefa) && $numIdTarefa != 0) {
        $objRelTarefaOperacaoDTO = new RelTarefaOperacaoDTO();
        $objRelTarefaOperacaoDTO->retStrCodigoOperacao();
        $objRelTarefaOperacaoDTO->setNumIdTarefa($numIdTarefa);

        $objRelTarefaOperacaoBD = new RelTarefaOperacaoBD($this->inicializarObjInfraIBanco());
        $objRelTarefaOperacaoDTO = $objRelTarefaOperacaoBD->consultar($objRelTarefaOperacaoDTO);

      if($objRelTarefaOperacaoDTO != null) {
        $strCodigoOperacao = $objRelTarefaOperacaoDTO->getStrCodigoOperacao();
      }
    }

      return $strCodigoOperacao;
  }

  public function obterIdTarefaSEIMapeado($strCodigoOperacao)
    {
      return self::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_EXTERNO;
  }


    /**
     * Cancela um tramite externo de um procedimento para outra unidade, gera
     * falha caso a unidade de destino já tenha começado a receber o procedimento.
     *
     * @param  type $idTramite
     * @param  type $idProtocolo
     * @throws Exception|InfraException
     */
  public function cancelarTramite($idTramite)
    {
      $endpoint = "tramites/{$idTramite}";
    try{
        $parametros = [
        'IDT' => $idTramite
        ];

        $this->delete($endpoint, $parametros);
            
    } catch(\Exception $e) {
        $mensagem = "Falha no cancelamento de trâmite de processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

    /**
     * Método que faz a recusa de um trâmite
     *
     * @param  integer $idTramite
     * @param  string  $justificativa
     * @param  integer $motivo
     * @return mixed
     * @throws InfraException
     */
  public function recusarTramite($idTramite, $justificativa, $motivo)
    {
    try {
        $endpoint = "tramites/{$idTramite}/recusa";
        $objProcessoEletronicoRN = new ProcessoEletronicoRN();
        
        $parametros = [
        'justificativa' => utf8_encode($objProcessoEletronicoRN->reduzirCampoTexto($justificativa, 1000)),
        'motivo' => $motivo
        ];

        $this->post($endpoint, $parametros);

    } catch (Exception $e) {
        $mensagem = "Falha na recusa de trâmite de processo";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  public function cadastrarTramitePendente($numIdentificacaoTramite, $idAtividadeExpedicao)
    {
    try {
        $tramitePendenteDTO = new TramitePendenteDTO();
        $tramitePendenteDTO->setNumIdTramite($numIdentificacaoTramite);
        $tramitePendenteDTO->setNumIdAtividade($idAtividadeExpedicao);
        $tramitePendenteBD = new TramitePendenteBD($this->getObjInfraIBanco());
        $tramitePendenteBD->cadastrar($tramitePendenteDTO);
    } catch (\Exception $e) {
        $mensagem = "Falha no cadastramento de trâmite pendente";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  public function isDisponivelCancelarTramite($strProtocolo = '')
    {
      //Obtem o id_rh que representa a unidade no barramento
      $objPenParametroRN = new PenParametroRN();
      $numIdRespositorio = $objPenParametroRN->getParametro('PEN_ID_REPOSITORIO_ORIGEM');

      //Obtem os dados da unidade
      $objPenUnidadeDTO = new PenUnidadeDTO();
      $objPenUnidadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
      $objPenUnidadeDTO->retNumIdUnidadeRH();

      $objGenericoBD = new GenericoBD($this->inicializarObjInfraIBanco());
      $objPenUnidadeDTO = $objGenericoBD->consultar($objPenUnidadeDTO);

      //Obtem os dados do último trâmite desse processo no barramento
      $objProtocoloDTO = new ProtocoloDTO();
      $objProtocoloDTO->setStrProtocoloFormatado($strProtocolo);
      $objProtocoloDTO->retDblIdProtocolo();

      $objProtocoloRN = new ProtocoloRN();
      $objProtocoloDTO = $objProtocoloRN->consultarRN0186($objProtocoloDTO);

      $objTramiteDTO = new TramiteDTO();
      $objTramiteDTO->setNumIdProcedimento($objProtocoloDTO->retDblIdProtocolo());
      $objTramiteDTO->setOrd('Registro', InfraDTO::$TIPO_ORDENACAO_DESC);
      $objTramiteDTO->setNumMaxRegistrosRetorno(1);
      $objTramiteDTO->retNumIdTramite();

      $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
      $arrObjTramiteDTO = $objTramiteBD->listar($objTramiteDTO);

    if(!$arrObjTramiteDTO) {
        return false;
    }

      $objTramiteDTO = $arrObjTramiteDTO[0];

    try {
        $parametros = new stdClass();
        $parametros->filtroDeConsultaDeTramites = new stdClass();
        $parametros->filtroDeConsultaDeTramites->IDT = $objTramiteDTO->getNumIdTramite();
        $parametros->filtroDeConsultaDeTramites->remetente = new stdClass();
        $parametros->filtroDeConsultaDeTramites->remetente->identificacaoDoRepositorioDeEstruturas = $numIdRespositorio;
        $parametros->filtroDeConsultaDeTramites->remetente->numeroDeIdentificacaoDaEstrutura = $objPenUnidadeDTO->getNumIdUnidadeRH();

        $objMeta = $this->tentarNovamenteSobErroHTTP(
            function ($objPenWs) use ($parametros) {
                return $objPenWs->consultarTramites($parametros);
            }
        );

      if($objMeta->tramitesEncontrados) {
        $arrObjMetaTramite = !is_array($objMeta->tramitesEncontrados->tramite) ? [$objMeta->tramitesEncontrados->tramite] : $objMeta->tramitesEncontrados->tramite;
        $objMetaTramite = $arrObjMetaTramite[0];

        $strSituacoesDisponíveisCancelamento = [static::$STA_SITUACAO_TRAMITE_INICIADO, static::$STA_SITUACAO_TRAMITE_COMPONENTES_ENVIADOS_REMETENTE, static::$STA_SITUACAO_TRAMITE_METADADOS_RECEBIDO_DESTINATARIO, static::$STA_SITUACAO_TRAMITE_COMPONENTES_RECEBIDOS_DESTINATARIO];

        if(in_array($objMetaTramite->situacaoAtual, $strSituacoesDisponíveisCancelamento)) {
              return true;
        }
      }

        return false;
    }
    catch(SoapFault|Exception $e) {
        return false;
    }
  }

  public function consultarHipotesesLegais($ativos = true)
    {
      $endpoint = "hipoteses";
 
      $parametros = [
      'ativos' => $ativos
      ];
 
      try {
          $arrResultado = $this->get($endpoint, $parametros);
 
        if (empty($arrResultado)) {
            return [];
        }
       
          return $arrResultado;
 
      } catch(Exception $e){
          $mensagem = "Falha na obtenção de hipóteses legais";
          $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
          throw new InfraException($mensagem, $e, $detalhes);
      }
  }

  protected function contarConectado(ProcessoEletronicoDTO $objProcessoEletronicoDTO)
    {
    try {
        $objProcessoEletronicoBD = new ProcessoEletronicoBD($this->getObjInfraIBanco());
        return $objProcessoEletronicoBD->contar($objProcessoEletronicoDTO);
    }catch(Exception $e){
        $mensagem = "Falha na contagem de processos eletrônicos registrados";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  protected function consultarConectado(ProcessoEletronicoDTO $objProcessoEletronicoDTO)
    {
    try {
        $objProcessoEletronicoBD = new ProcessoEletronicoBD($this->getObjInfraIBanco());
        return $objProcessoEletronicoBD->consultar($objProcessoEletronicoDTO);
    }catch(Exception $e){
        $mensagem = "Falha na contagem de processos eletrônicos registrados";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }


  protected function tentarNovamenteSobErroHTTP($callback, $numTentativa = 1)
    {
    try {
        return $callback($this->getObjPenWs());
    } catch (\SoapFault $fault) {
      if(in_array($fault->faultcode, ["HTTP", "WSDL"]) && $this->numTentativasErro >= $numTentativa) {
          sleep(self::WS_ESPERA_RECONEXAO);
          return $this->tentarNovamenteSobErroHTTP($callback, ++$numTentativa);
      } else {
          throw $fault;
      }
    }
  }

  public static function bloquearProcesso($parDblIdProcedimento)
    {
    try{
      $objEntradaBloquearProcessoAPI = new EntradaBloquearProcessoAPI();
      $objEntradaBloquearProcessoAPI->setIdProcedimento($parDblIdProcedimento);

      $objSeiRN = new SeiRN();
      $objSeiRN->bloquearProcesso($objEntradaBloquearProcessoAPI);
    } catch (InfraException $e) {
        throw new InfraException("Erro ao bloquear processo", $e);
    }
  }

  public static function desbloquearProcesso($parDblIdProcedimento)
    {
    try{
        $objEntradaDesbloquearProcessoAPI = new EntradaDesbloquearProcessoAPI();
        $objEntradaDesbloquearProcessoAPI->setIdProcedimento($parDblIdProcedimento);

        $objSeiRN = new SeiRN();
        $objSeiRN->desbloquearProcesso($objEntradaDesbloquearProcessoAPI);
    } catch (InfraException $e) {
        throw new ProcessoNaoPodeSerDesbloqueadoException("Erro ao desbloquear processo", 1, $e);
    }
  }

  public static function comparacaoOrdemAjustadaDocumentos($parDocumento1, $parDocumento2)
    {
    if (is_array($parDocumento1)) {
        $numOrdemDocumento1 = isset($parDocumento1['ordemAjustada']) ? intval($parDocumento1['ordemAjustada']) : intval($parDocumento1['ordem']);
        $numOrdemDocumento2 = isset($parDocumento2['ordemAjustada']) ? intval($parDocumento2['ordemAjustada']) : intval($parDocumento2['ordem']);
    }
    else{
        $numOrdemDocumento1 = isset($parDocumento1->ordemAjustada) ? intval($parDocumento1->ordemAjustada) : intval($parDocumento1->ordem);
        $numOrdemDocumento2 = isset($parDocumento2->ordemAjustada) ? intval($parDocumento2->ordemAjustada) : intval($parDocumento2->ordem);
    }

      return $numOrdemDocumento1 - $numOrdemDocumento2;
  }

  public static function comparacaoOrdemDocumentos($parDocumento1, $parDocumento2)
    {   
      $numOrdemDocumento1 = intval($parDocumento1->ordem);
      $numOrdemDocumento2 = intval($parDocumento2->ordem);
      return $numOrdemDocumento1 - $numOrdemDocumento2;
  }

  public static function comparacaoOrdemComponenteDigitais($parComponenteDigital1, $parComponenteDigital2)
    {  
      $numOrdemComponenteDigital1 = intval($parComponenteDigital1->ordem);
      $numOrdemComponenteDigital2 = intval($parComponenteDigital2->ordem);
      return $numOrdemComponenteDigital1 - $numOrdemComponenteDigital2;
  }

  public static function obterDocumentosProtocolo($parObjProtocolo, $parBolExtrairAnexados = false)
    {
      $arrObjDocumento = [];
    if(isset($parObjProtocolo->documentos)) {
        $arrObjProtocolo = is_array($parObjProtocolo->documentos) ? $parObjProtocolo->documentos : [$parObjProtocolo->documentos];
        usort($arrObjProtocolo, ["ProcessoEletronicoRN", "comparacaoOrdemAjustadaDocumentos"]);

        //Tratamento recursivo para processos anexados
      foreach ($arrObjProtocolo as $objProtocolo) {        
        $bolEhProcessoAnexado = $objProtocolo->staTipoProtocolo == ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO;
        if($parBolExtrairAnexados && $bolEhProcessoAnexado) {
            $arrProtocolosAnexados = ProcessoEletronicoRN::obterDocumentosProtocolo($objProtocolo, $parBolExtrairAnexados);
            $arrObjDocumento = array_merge($arrObjDocumento, $arrProtocolosAnexados);
        } else {

          if(!$bolEhProcessoAnexado) {
                $objProtocolo->idProcedimentoSEI = $parObjProtocolo->idProcedimentoSEI;
          }

            $objProtocolo->idProtocoloSEI = ($bolEhProcessoAnexado) ? $objProtocolo->idProcedimentoSEI : $objProtocolo->idDocumentoSEI;
            $arrObjDocumento[] = $objProtocolo;
        }
      }
    } else {
        //Quando se tratar de um Documento Avulso, a ordem será sempre 1
        $parObjProtocolo->ordem = 1;
        $parObjProtocolo->ordemAjustada = 1;
        $parObjProtocolo->componentesDigitais = self::obterComponentesDocumentos($parObjProtocolo);
        return [$parObjProtocolo];
    }

    if($parBolExtrairAnexados) {
        usort($arrObjDocumento, ["ProcessoEletronicoRN", "comparacaoOrdemDocumentos"]);
    }

      $arrObjDocumentoPadronizados = ($parBolExtrairAnexados) ? $arrObjDocumento : $arrObjProtocolo;

    foreach ($arrObjDocumentoPadronizados as $documento) {     
        $documento->componentesDigitais = self::obterComponentesDocumentos($documento);
    }

      return $arrObjDocumentoPadronizados;
  }


  public static function obterComponentesDocumentos($parObjDocumento)
    {
             
      $arrObjComponenteDigital = [];
    if (isset($parObjDocumento->componentesDigitais)) {
        $arrObjComponenteDigital = is_array($parObjDocumento->componentesDigitais) ? $parObjDocumento->componentesDigitais : [$parObjDocumento->componentesDigitais];
        usort($arrObjComponenteDigital, ["ProcessoEletronicoRN", "comparacaoOrdemComponenteDigitais"]);
    }
  
      return $arrObjComponenteDigital;
  }      

    /**
     * Retorna a referência para o processo ou documento avulso
     *
     * @param  stdclass $parobjMetadadosProcedimento
     * @return Mixed Protocolo representado um processo ou um documento avulso
     */
  public static function obterProtocoloDosMetadados($parobjMetadadosProcedimento)
    {
      $objProcesso = $parobjMetadadosProcedimento->metadados->processo;
      $objDocumento = $parobjMetadadosProcedimento->metadados->documento;
      $objProtocolo = $objProcesso ?? $objDocumento;

      //Caso seja processo receberá em staTipoProtocolo P e caso seja documento avulso receberá D
      $objProtocolo->staTipoProtocolo = isset($objProcesso) ? ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO : ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_DOCUMENTO_AVULSO;

      return $objProtocolo;
  }

    /**
     * Busca a unidade ao qual o processo foi anteriormente expedido.
     * Caso seja o primeiro trâmite, considera a unidade atual
     *
     * @return integer Id da unidade
     */
  public static function obterUnidadeParaRegistroDocumento($parDblIdProcedimento)
    {
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setStrIdTarefaModuloTarefa(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO);
      $objAtividadeDTO->setDblIdProcedimentoProtocolo($parDblIdProcedimento);
      $objAtividadeDTO->setOrd('Conclusao', InfraDTO::$TIPO_ORDENACAO_DESC);
      $objAtividadeDTO->setNumMaxRegistrosRetorno(1);
      $objAtividadeDTO->retNumIdUnidade();

      $objAtividadeRN = new AtividadeRN();
      $arrObjAtividadeDTO = $objAtividadeRN->listarRN0036($objAtividadeDTO);
      $numIdUnidade = SessaoSEI::getInstance()->getNumIdUnidadeAtual();

    if(!empty($arrObjAtividadeDTO)) {
        $objAtividadeDTO = $arrObjAtividadeDTO[0];
        $numIdUnidade = $objAtividadeDTO->getNumIdUnidade();
    }

      return $numIdUnidade;
  }

  /**
   * Busca a unidade ao qual o processo foi anteriormente expedido, caso exista algum andamento aberto.
   * Caso não exista, considera a unidade atual
   *
   * @param  integer $parDblIdProcedimento
   * @return integer Id da unidade
   */
  public static function obterUnidadeComAndamentoAberto($parDblIdProcedimento)
    {
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDblIdProtocolo($parDblIdProcedimento);
      $objAtividadeDTO->setDthConclusao(null);
      $objAtividadeDTO->setOrdNumIdAtividade(InfraDTO::$TIPO_ORDENACAO_DESC);
      $objAtividadeDTO->setNumMaxRegistrosRetorno(1);
      $objAtividadeDTO->retNumIdUnidade();

      $objAtividadeRN = new AtividadeRN();
      $arrObjAtividadeDTO = (array) $objAtividadeRN->listarRN0036($objAtividadeDTO);

    if (!empty($arrObjAtividadeDTO)) {
        return $arrObjAtividadeDTO[0]->getNumIdUnidade();
    }

      return self::obterUnidadeParaRegistroDocumento($parDblIdProcedimento);
  }

    /**
     * Método responsável por obter os componentes digitais do documento
     *
     * @param  $parObjDocumento
     * @return array
     */
  public static function obterComponentesDigitaisDocumento($parObjDocumento)
    {
      $arrObjComponenteDigital = [];
    if(isset($parObjDocumento->componentesDigitais)) {
        $arrObjComponenteDigital = is_array($parObjDocumento->componentesDigitais) ? $parObjDocumento->componentesDigitais : [$parObjDocumento->componentesDigitais];
    }

      return $arrObjComponenteDigital;
  }


    /**
     * Método responsável pelo desmembramento de processos anexados
     *
     * Método responsável por desmembrar os metadados do processo recebido caso ele possua outros processos anexados
     * O desmembramento é necessário para que o processo possa ser recriado na mesma estrutura original, ou seja, em vários
     * processos diferentes, um anexado ao outro
     *
     * @param object $parObjProtocolo
     *
     * @return $objProtocolo
     */
  public static function desmembrarProcessosAnexados($parObjProtocolo)
    {

    if(!ProcessoEletronicoRN::existeProcessoAnexado($parObjProtocolo)) {
        return $parObjProtocolo;
    }

      $arrObjRefProcessosAnexados = [];
      $objProcessoPrincipal = clone $parObjProtocolo;
      $objProcessoPrincipal->documentos = [];
      $arrObjDocumentosOrdenados = ProcessoEletronicoRN::obterDocumentosProtocolo($parObjProtocolo, true);
      usort($arrObjDocumentosOrdenados, ["ProcessoEletronicoRN", "comparacaoOrdemDocumentos"]);

      // Agrupamento dos documentos por processo
    foreach ($arrObjDocumentosOrdenados as $objDocumento) {
        $bolDocumentoAnexado = ProcessoEletronicoRN::documentoFoiAnexado($parObjProtocolo, $objDocumento);
        $strProtocoloProcAnexado = ($bolDocumentoAnexado) ? $objDocumento->protocoloDoProcessoAnexado : $objProcessoPrincipal->protocolo;

        // Cria uma nova presentação para o processo anexado identico ao processo principal
        // As informações do processo anexado não são consideradas pois não existem metadados no modelo do PEN,
        // existe apenas o número do protocolo de referência
      if($bolDocumentoAnexado && !array_key_exists($strProtocoloProcAnexado, $arrObjRefProcessosAnexados)) {
          $objProcessoAnexado = clone $objProcessoPrincipal;
          $objProcessoAnexado->documentos = [];
          $objProcessoAnexado->protocolo = $strProtocoloProcAnexado;
          $objProcessoAnexado->ordemAjustada = count($objProcessoPrincipal->documentos) + 1;
          $objProcessoPrincipal->documentos[] = $objProcessoAnexado;
          $arrObjRefProcessosAnexados[$strProtocoloProcAnexado] = $objProcessoAnexado;
      }

        $objProcessoDoDocumento = ($bolDocumentoAnexado) ? $arrObjRefProcessosAnexados[$strProtocoloProcAnexado] : $objProcessoPrincipal;
        $objDocumentoReposicionado = clone $objDocumento;
        $objDocumentoReposicionado->ordemAjustada = count($objProcessoDoDocumento->documentos) + 1;
        $objProcessoDoDocumento->documentos[] = $objDocumentoReposicionado;
    }

      return $objProcessoPrincipal;
  }

    /**
     * Identifica se o protocolo recebido possui outros processos anexados
     *
     * @param  stdClass $parObjProtocolo
     * @return bool
     */
  public static function existeProcessoAnexado($parObjProtocolo)
    {
      $arrObjDocumentos = ProcessoEletronicoRN::obterDocumentosProtocolo($parObjProtocolo, true);

      // Verifica se existe algum processo anexado, retornando a referência original do processo caso não exista
      $bolExisteProcessoAnexado = array_reduce(
          $arrObjDocumentos, function ($bolExiste, $objDoc) {
              return $bolExiste || ProcessoEletronicoRN::documentoFoiAnexado($parObjProtocolo, $objDoc);
          }
      );

      return $bolExisteProcessoAnexado;
  }


  public static function obterTamanhoBlocoTransferencia()
    {
      $numTamanhoBlocoMB = ProcessoEletronicoRN::WS_TAMANHO_BLOCO_TRANSFERENCIA;

    try{
        $numTamanhoBlocoMB = ConfiguracaoModPEN::getInstance()->getValor(
            "PEN",
            "TamanhoBlocoArquivoTransferencia",
            false,
            ProcessoEletronicoRN::WS_TAMANHO_BLOCO_TRANSFERENCIA
        );

        // Limita valores possíveis entre 1MB e 200MB
        $numTamanhoBlocoMB = intval($numTamanhoBlocoMB) ?: ProcessoEletronicoRN::WS_TAMANHO_BLOCO_TRANSFERENCIA;
        $numTamanhoBlocoMB = max(min($numTamanhoBlocoMB, 200), 1);
    } catch(Exception $e){
        $strMensagem = "Erro na recuperação do tamanho do bloco de arquivos para transferência para o Tramita.gov.br. Parâmetro [TamanhoBlocoArquivoTransferencia]. Detalhes: " . $e->getMessage();
        LogSEI::getInstance()->gravar($strMensagem, InfraLog::$ERRO);
    }
    finally{
      if (empty($numTamanhoBlocoMB)) {
          $numTamanhoBlocoMB = ProcessoEletronicoRN::WS_TAMANHO_BLOCO_TRANSFERENCIA;
      }
    }

      return $numTamanhoBlocoMB;
  }


    /**
     * Identifica se um determinado documento recebido pelo PEN originou-se de uma anexação de processos
     *
     * @return bool
     */
  private static function documentoFoiAnexado($parObjProtocolo, $parObjDocumento)
    {
      return (
      isset($parObjDocumento->protocoloDoProcessoAnexado) &&
      !empty($parObjDocumento->protocoloDoProcessoAnexado) &&
      $parObjProtocolo?->protocolo != $parObjDocumento?->protocoloDoProcessoAnexado
      );
  }

    /**
     * Testa a disponibilidade do Barramento de Serviços do PEN
     *
     * @return bool
     */
  public function validarDisponibilidade()
    {
    try {
        $objVerificadorInstalacaoRN = new VerificadorInstalacaoRN();
        $objVerificadorInstalacaoRN->verificarConexaoBarramentoPEN();
    } catch (\Exception $e) {
        throw new InfraException("Módulo do Tramita: Falha de comunicação com o Tramita GOV.BR. Por favor, tente novamente mais tarde.", $e);
    }
  }

    /**
     * Recupera os dados do último trâmite de recebimento válido realizado para determinado número de processo eletrônico
     *
     * @return void
     */
  protected function consultarUltimoTramiteRecebidoConectado(ProcessoEletronicoDTO $parObjProcessoEletronicoDTO)
    {
      $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
      return $objTramiteBD->consultarUltimoTramite($parObjProcessoEletronicoDTO, ProcessoEletronicoRN::$STA_TIPO_TRAMITE_RECEBIMENTO);
  }

    /**
     * Recupera os dados do último trâmite válido realizado para determinado número de processo eletrônico
     *
     * @return void
     */
  protected function consultarUltimoTramiteConectado(ProcessoEletronicoDTO $parObjProcessoEletronicoDTO)
    {
      $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
      return $objTramiteBD->consultarUltimoTramite($parObjProcessoEletronicoDTO);
  }


    /**
     * Lista componentes digitais de determinado trâmite
     *
     * @return void
     */
  protected function listarComponentesDigitaisConectado(TramiteDTO $parObjTramiteDTO, $dblIdDocumento = null)
    {
      $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
      return $objComponenteDigitalBD->listarComponentesDigitaisPeloTramite($parObjTramiteDTO->getNumIdTramite(), $dblIdDocumento);
  }

    /**
     * Verifica a existência de algum documento contendo outro referenciado no próprio processo
     *
     * @return void
     */
  protected function possuiComponentesComDocumentoReferenciadoConectado(TramiteDTO $parObjTramiteDTO)
    {
      $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
      return $objComponenteDigitalBD->possuiComponentesComDocumentoReferenciado($parObjTramiteDTO);
  }

    /**
     * Aplica redução do texto de uma propriedade do modelo de dados, adicionando reticências ao final da string
     *
     * @param  str $parStrTexto   Texto a ser reduzido pela função
     * @param  int $parNumTamanho Tamanho do texto para redução
     * @return void
     */
  public function reduzirCampoTexto($parStrTexto, $parNumTamanho)
    {
      $strTexto = $parStrTexto;
    if(!is_null($parStrTexto) && strlen($parStrTexto) > $parNumTamanho) {
        $strReticencias = ' ...';
        $numTamanhoMaximoPalavra = 20;

        $strTexto = trim(substr($parStrTexto, 0, $parNumTamanho));
        $arrStrTokens = explode(' ', $strTexto);
        $strUltimaPalavra = $arrStrTokens[count($arrStrTokens) - 1];

        $numTamanhoUltimaPalavra = strlen($strUltimaPalavra) > $numTamanhoMaximoPalavra ? strlen($strReticencias) : strlen($strUltimaPalavra);
        $numTamanhoUltimaPalavra = $numTamanhoUltimaPalavra < strlen($strReticencias) ? strlen($strReticencias) : $numTamanhoUltimaPalavra;
        $strTexto = substr($strTexto, 0, strlen($strTexto) - $numTamanhoUltimaPalavra);
        $strTexto = trim($strTexto) . $strReticencias;
    }

      return $strTexto;
  }

  public static function descompactarComponenteDigital($strCaminhoAnexoCompactado, $numOrdemComponenteDigital)
    {

    if(!is_readable($strCaminhoAnexoCompactado)) {
        throw new InfraException("Módulo do Tramita: Anexo de documento não pode ser localizado");
    }

      $objAnexoRN = new AnexoRN();
      $strNomeArquivoTemporario = DIR_SEI_TEMP . '/' . $objAnexoRN->gerarNomeArquivoTemporario();

      $arrStrNomeArquivos = [];
      $zipArchive = new ZipArchive();
    if($zipArchive->open($strCaminhoAnexoCompactado)) {
      try {
        for($i = 0; $i < $zipArchive->numFiles; $i++){
          $arrStrNomeArquivos[] = $zipArchive->getNameIndex($i);
        }

          $strNomeComponenteDigital = $arrStrNomeArquivos[$numOrdemComponenteDigital - 1];
          $strPathArquivoNoZip = "zip://".$strCaminhoAnexoCompactado."#".$strNomeComponenteDigital;
          copy($strPathArquivoNoZip, $strNomeArquivoTemporario);
      } finally {
          $zipArchive->close();
      }
    } else {
        throw new InfraException("Módulo do Tramita: Falha na leitura dos componentes digitais compactados em $strCaminhoAnexoCompactado");
    }

      return [$strNomeArquivoTemporario, $strNomeComponenteDigital];
  }


    /**
     * Recupera a lista de todos os documentos do processo, principal ou anexados, mantendo a ordem correta entre eles e indicando qual
     * sua atual associação com o processo
     *
     * @param  Num                                                                            $idProcedimento
     * @param  Num parDblIdDocumento Filtro de dados de associação de um documento específico
     * @return array Lista de Ids dos documentos do processo em ordem
     */
  public function listarAssociacoesDocumentos($idProcedimento)
    {
    if(!isset($idProcedimento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $idProcedimento não informado.');
    }

      //Recupera toda a lista de documentos vinculados ao processo, considerando a ordenação definida pelo usuário
      $arrTipoAssociacao = [RelProtocoloProtocoloRN::$TA_DOCUMENTO_ASSOCIADO, RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO, RelProtocoloProtocoloRN::$TA_PROCEDIMENTO_ANEXADO];

      $objRelProtocoloProtocoloDTO = new RelProtocoloProtocoloDTO();
      $objRelProtocoloProtocoloDTO->retDblIdRelProtocoloProtocolo();
      $objRelProtocoloProtocoloDTO->retDblIdProtocolo1();
      $objRelProtocoloProtocoloDTO->retDblIdProtocolo2();
      $objRelProtocoloProtocoloDTO->retStrStaAssociacao();
      $objRelProtocoloProtocoloDTO->setStrStaAssociacao($arrTipoAssociacao, InfraDTO::$OPER_IN);
      $objRelProtocoloProtocoloDTO->setDblIdProtocolo1($idProcedimento);
      $objRelProtocoloProtocoloDTO->setOrdNumSequencia(InfraDTO::$TIPO_ORDENACAO_ASC);

      $objRelProtocoloProtocoloRN = new RelProtocoloProtocoloRN();
      $arrObjRelProtocoloProtocoloDTO = $objRelProtocoloProtocoloRN->listarRN0187($objRelProtocoloProtocoloDTO);

      $arrIdDocumentos = [];
    foreach($arrObjRelProtocoloProtocoloDTO as $objRelProtocoloProtocoloDTO) {
      if (in_array($objRelProtocoloProtocoloDTO->getStrStaAssociacao(), [RelProtocoloProtocoloRN::$TA_DOCUMENTO_ASSOCIADO, RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO])) {
          // Adiciona documentos em ordem presentes diretamente ao processo
          $arrIdDocumentos[] = ["IdProtocolo" => $objRelProtocoloProtocoloDTO->getDblIdProtocolo2(), "StaAssociacao" => $objRelProtocoloProtocoloDTO->getStrStaAssociacao()];
      } elseif($objRelProtocoloProtocoloDTO->getStrStaAssociacao() == RelProtocoloProtocoloRN::$TA_PROCEDIMENTO_ANEXADO) {
          // Adiciona documentos presente no processo anexado, mantendo a ordem de todo o conjunto
          $numIdProtocoloAnexado = $objRelProtocoloProtocoloDTO->getDblIdProtocolo2();
          $arrIdDocumentosAnexados = $this->listarAssociacoesDocumentos($numIdProtocoloAnexado);
          $arrIdDocumentos = array_merge($arrIdDocumentos, $arrIdDocumentosAnexados);
      }
    }
      return $arrIdDocumentos;
  }

    /**
     * Converter arrays associativo para objetos
     */
  public function converterArrayParaObjeto($array)
    {
    if (is_array($array)) {
        // Verificar se o array é associativo
      if (self::verificarSeArrayAssociativo($array)) {
        $object = new stdClass();
        foreach ($array as $key => $value) {
            $object->$key = $this->converterArrayParaObjeto($value);
        }
        return $object;
      } else {
          // Para arrays indexados, manter como está
          return array_map([self::class, 'converterArrayParaObjeto'], $array);
      }
    }
    
      return $array;
  }
    
  private static function verificarSeArrayAssociativo(array $array)
    {
      return array_keys($array) !== range(0, count($array) - 1);
  }
    

    /**
     * Consulta as estruturas de um repositório de estruturas.
     *
     * @param  int   $idRepositorioEstrutura O ID do repositório de estruturas.
     * @param  array $parametros             Parâmetros adicionais para a consulta.
     * @throws InfraException Falha na obtenção de unidades externas.
     * @return array
     */
  public function consultarEstruturas($idRepositorioEstrutura, $parametros = [])
    {
      $endpoint = "repositorios-de-estruturas/{$idRepositorioEstrutura}/estruturas-organizacionais";
    try {
        return $this->get($endpoint, $parametros);
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }

      /**
       * Consulta as estruturas de um repositório de estruturas.
       *
       * @param  int   $idRepositorioEstrutura O ID do repositório de estruturas.
       * @param  array $parametros             Parâmetros adicionais para a consulta.
       * @throws InfraException Falha na obtenção de unidades externas.
       * @return array
       */
  public function buscarEstruturaRest($idRepositorioEstrutura, $idUnidadeRH)
    {
      $endpoint = "repositorios-de-estruturas/{$idRepositorioEstrutura}/estruturas-organizacionais/{$idUnidadeRH}";
    try {
        return $this->get($endpoint);
    } catch (Exception $e) {
        $mensagem = "Falha na obtenção de unidades externas";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        LogSEI::getInstance()->gravar($detalhes, InfraLog::$ERRO);
        throw new InfraException($mensagem, $e, $mensagem);
    }
  }

  //Incluída este método isJson porque o endpoint componente-digital-parcial não retorna um Json como os demais endpoints.
  //TODO: Na versão php 8.3, poderemos usar a função Json_validate
  private function isJson($string) {
    json_decode($string);
    return json_last_error() === JSON_ERROR_NONE;
  }
    /**
     * Iniciar requisição HTTP utilizado para comunicação Webservice REST
     */
  private function getArrPenWsRest($method, $endpoint, $options = []) 
    {
    try {
        $arrResultado = $this->strClientGuzzle->request($method, $endpoint, $options);
        $base64 = $arrResultado->getBody()->getContents();
        
      if($this->isJson($base64)){
        $objResposta = json_decode($base64, false);
      }else{
        $objResposta = $base64;
      }
        
      if (is_array($objResposta)) {
        return (object) $objResposta;
      }

        return $objResposta;
    } catch (RequestException $e) {
        $erroResposta = $e->hasResponse() ? json_decode($e->getResponse()->getBody()->getContents()) : null;
        
        // Lança uma nova exceção com os detalhes do RequestException
        throw new Exception(
            json_encode(
                [
                'error' => true,
                'codigoErro' => $e->hasResponse() ? $erroResposta->codigoErro : null,
                'message' => $e->hasResponse() ? $erroResposta->mensagem : $e->getMessage(),
                'exception' => $e->getMessage(),
                'details' => $e->hasResponse() ? (string) $e->getResponse()->getBody() : 'No response body'
                ]
            )
        );
    }
  }

  public function consultarEstruturaSimples($idRepositorioEstrutura, $numeroDeIdentificacaoDaEstrutura)
  {
    $endpoint = "repositorios-de-estruturas/{$idRepositorioEstrutura}/estruturas-organizacionais/$numeroDeIdentificacaoDaEstrutura";
    try {

      $arrResultado = $this->get($endpoint);

      $objResposta = new stdClass();
      $objResposta->totalDeRegistros = 0;
      
      if (!is_null($arrResultado) && !empty($arrResultado)) {
          $objResposta->estruturas = new stdClass();
          $objResposta->estruturas->item = $arrResultado;
          $objResposta->totalDeRegistros = 1;
      }

      return $objResposta;
    } catch (Exception $e) {
      $mensagem = $this->tratarCodigoErro($idRepositorioEstrutura, $e->getMessage(), "Falha na obtenção de unidades externas");
      $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
      throw new InfraException($mensagem, $e, $detalhes);
    }
  }

  public function reproduzirUltimoTramite($nre, $idRepositorioDoDestinatario, $idEstruturaDoDestinatario)
  {
    try {
        $endpoint = "NREs/{$nre}/destinatarios/{$idRepositorioDoDestinatario}/{$idEstruturaDoDestinatario}/reproducoes-de-tramite";
        $objProcessoEletronicoRN = new ProcessoEletronicoRN();
        $objResposta = $this->post($endpoint);
      if ($objResposta != null) {
        return $objResposta; 
      } else {
        return false;
      }
    } catch (Exception $e) {
        $mensagem = "Falha na reprodução do último trâmite do processo";
        $arrayException = json_decode(mb_convert_encoding($e->getMessage(), 'UTF-8', 'ISO-8859-1'), true);
        $msg_esperada = "NRE, '$nre', já possui trâmite em andamento para este destinatário";
        // Expressão regular para buscar o texto com o número do processo como coringa
        $regex = '/Não é possível executar o serviço de reprodução de trâmite do processo \d{5}\.\d{6}\/\d{4}-\d{2}, pois não há componentes digitais válidos a serem reproduzidos/';
      if (mb_convert_encoding($arrayException['message'], 'ISO-8859-1', 'UTF-8') == $msg_esperada || preg_match($regex, mb_convert_encoding($arrayException['message'], 'ISO-8859-1', 'UTF-8'))) {
        return $arrayException;
      } else {
        $detalhes = $this->tratarFalhaWebService($e);
        throw new InfraException($mensagem, $e, $detalhes);
      }
    }
  }

  /**
   * Valida se o processo é de múltiplos órgãos, verificando a existência da propriedade adicional 'multiplosOrgaos' nos metadados do processo
   * @param int $numIdProcedimento
   * @return bool
   */
  public function validarProcessoMultiplosOrgaos($numIdProcedimento)
  {
      $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
      $objProcessoEletronicoDTO->setDblIdProcedimento($numIdProcedimento);
      $objTramiteBD = new TramiteBD(BancoSEI::getInstance());

      $objTramiteDTO = $objTramiteBD->consultarPrimeiroTramite($objProcessoEletronicoDTO);
    if ($objTramiteDTO === null) {
      return false;
    }

    try {
        $objProcessoEletronicoRN = new ProcessoEletronicoRN();
        $arrObjTramites = $objProcessoEletronicoRN->consultarTramites($objTramiteDTO->getNumIdTramite());
      if (empty($arrObjTramites)) {
          return false;
      }
        $objMetadados = $arrObjTramites[0];
    } catch (Exception $e) {
      LogSEI::getInstance()->gravar("Erro ao consultar trâmite para o processo $numIdProcedimento: " . $e->getMessage(), InfraLog::$ERRO);
      return false;
    }

      // Validar se unidade destino do multiplos órgãos existe na base de unidades do SEI
      $objUnidadeDTO = new PenUnidadeDTO();
      $objUnidadeDTO->setNumIdUnidadeRH($objMetadados->destinatario->numeroDeIdentificacaoDaEstrutura);
      $objUnidadeDTO->retNumIdUnidade();

      $objPenUnidadeRN = new PenUnidadeRN();
    if ($objPenUnidadeRN->contar($objUnidadeDTO) == 0) {
      return false;
    }

      // Verificar se o processo é de múltiplos órgãos
      $propriedadesAdicionais = (
          isset($objMetadados->propriedadesAdicionais) &&
          is_array($objMetadados->propriedadesAdicionais)
      )
          ? $objMetadados->propriedadesAdicionais
          : [];
    if (in_array('multiplosOrgaos', array_column($propriedadesAdicionais, 'chave'))) {
      foreach ($propriedadesAdicionais as $valor) {
        if ($valor->chave === 'multiplosOrgaos' && $valor->valor === 'true') {
          return true;
          break;
        }
      }
    }
        
      return false;
  }

  /**
   * Natureza do processo, definida pelo primeiro tramite concluido com sucesso (recibo recebido pelo remetente),
   * de envio ou de recebimento. Tramites cancelados, recusados ou nao concluidos sao pulados.
   * true = aberto (multiplosOrgaos=true), false = fechado, null = nenhum tramite concluido ou metadados indisponiveis.
   * Essa natureza nao muda depois do tramite inicial, independente do mapeamento de envio parcial.
   *
   * @param int $numIdProcedimento O identificador do procedimento SEI.
   *
   * @return bool|null Retorna true se o processo for de múltiplos órgãos, false se fechado, ou null se não houver trâmite concluído ou metadados indisponíveis.
   *
   * @throws Exception Lança uma exceção caso ocorra algum erro durante a consulta dos trâmites.
   */
  public function obterNaturezaTramiteInicial($numIdProcedimento)
  {
    try {
        $arrPrimeiroTramiteConcluido = $this->consultarPrimeiroTramiteConcluido($numIdProcedimento);
      if (is_null($arrPrimeiroTramiteConcluido) || is_null($arrPrimeiroTramiteConcluido['metadados'])) {
        return null;
      }

        return $this->verificarMultiplosOrgaosMetadados($arrPrimeiroTramiteConcluido['metadados']);
    } catch (Exception $e) {
        LogSEI::getInstance()->gravar("Erro ao identificar a natureza do processo $numIdProcedimento: " . $e->getMessage(), InfraLog::$ERRO);
    }

      return null;
  }

  /**
   * Primeiro tramite do processo concluido com sucesso (recibo recebido pelo remetente), de envio ou de
   * recebimento. Tramites cancelados, recusados ou nao concluidos sao pulados.
   *
   * O resultado encontrado fica memoizado por processo, porque a mesma pagina pergunta por ele mais de
   * uma vez (natureza do tramite inicial e unidade de envio) e cada consulta vai ao Barramento.
   *
   * @param int $numIdProcedimento O identificador do procedimento SEI.
   *
   * @return array|null ['tramite' => TramiteDTO, 'metadados' => object|null] do primeiro tramite concluido,
   *                    ou null quando nenhum tramite do processo foi concluido com sucesso.
   *
   * @throws Exception Lanca uma excecao caso ocorra algum erro durante a consulta dos tramites.
   */
  protected function consultarPrimeiroTramiteConcluido($numIdProcedimento)
  {
      // sprintf no lugar de cast: id_procedimento é double e (string) o converte para notação
      // científica a partir de 15 dígitos (precision=14), o que faria processos distintos
      // compartilharem a mesma chave
      $strChaveCache = sprintf('%.0F', $numIdProcedimento);

    if (array_key_exists($strChaveCache, self::$arrCachePrimeiroTramiteConcluido)) {
      return self::$arrCachePrimeiroTramiteConcluido[$strChaveCache];
    }

      $arrPrimeiroTramiteConcluido = $this->pesquisarPrimeiroTramiteConcluido($numIdProcedimento);

    if (!is_null($arrPrimeiroTramiteConcluido)) {
      if (count(self::$arrCachePrimeiroTramiteConcluido) >= self::$numMaxCachePrimeiroTramiteConcluido) {
          self::$arrCachePrimeiroTramiteConcluido = [];
      }

        self::$arrCachePrimeiroTramiteConcluido[$strChaveCache] = $arrPrimeiroTramiteConcluido;
    }

      return $arrPrimeiroTramiteConcluido;
  }

  /**
   * Descarta o cache do primeiro trâmite concluído, que deixa de valer quando um novo trâmite é
   * registrado no processo.
   *
   * @param int|null $numIdProcedimento Processo a ser descartado; sem ele, descarta o cache inteiro.
   *
   * @return void
   */
  public static function limparCachePrimeiroTramiteConcluido($numIdProcedimento = null)
  {
    if (is_null($numIdProcedimento)) {
        self::$arrCachePrimeiroTramiteConcluido = [];
        return;
    }

      unset(self::$arrCachePrimeiroTramiteConcluido[sprintf('%.0F', $numIdProcedimento)]);
  }

  /**
   * Consulta, sem passar pelo cache, o primeiro trâmite do processo concluído com sucesso.
   *
   * @param int $numIdProcedimento O identificador do procedimento SEI.
   *
   * @return array|null ['tramite' => TramiteDTO, 'metadados' => object|null] do primeiro trâmite concluído,
   *                    ou null quando nenhum trâmite do processo foi concluído com sucesso.
   *
   * @throws Exception Lança uma exceção caso ocorra algum erro durante a consulta dos trâmites.
   */
  private function pesquisarPrimeiroTramiteConcluido($numIdProcedimento)
  {
      $objTramiteBD = new TramiteBD(BancoSEI::getInstance());

      $objTramitePesquisaDTO = new TramiteDTO();
      $objTramitePesquisaDTO->retNumIdTramite();
      $objTramitePesquisaDTO->retNumIdUnidade();
      $objTramitePesquisaDTO->retStrStaTipoTramite();
      $objTramitePesquisaDTO->setNumIdProcedimento($numIdProcedimento);
      $objTramitePesquisaDTO->setStrStaTipoProtocolo(
          [ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO, ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_DOCUMENTO_AVULSO],
          InfraDTO::$OPER_IN
      );
      $objTramitePesquisaDTO->setOrdNumIdTramite(InfraDTO::$TIPO_ORDENACAO_ASC);
      $arrObjTramiteDTO = $objTramiteBD->listar($objTramitePesquisaDTO);

    foreach ($arrObjTramiteDTO as $objTramiteDTO) {
        $arrObjTramiteSucesso = $this->consultarTramites(
            $objTramiteDTO->getNumIdTramite(),
            null, null, null, null, null,
            ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECIBO_RECEBIDO_REMETENTE,
            1
        );
      if (empty($arrObjTramiteSucesso)) {
        continue;
      }

        $arrObjTramites = $this->consultarTramites($objTramiteDTO->getNumIdTramite());

        return [
          'tramite' => $objTramiteDTO,
          'metadados' => empty($arrObjTramites) ? null : $arrObjTramites[0],
        ];
    }

      return null;
  }

  /**
   * Unidade do SEI responsavel pelo envio do processo compartilhado com multiplos orgaos.
   *
   * O processo aberto e sincronizado fica restrito a duas unidades: a que realizou o envio, no orgao de
   * origem, e a que o recebeu, no orgao de destino. A unidade de envio e a que registrou o primeiro tramite
   * concluido com sucesso como aberto. No orgao de destino o primeiro tramite concluido e de recebimento,
   * por isso ali este metodo nao identifica unidade de envio alguma.
   *
   * @param int $numIdProcedimento O identificador do procedimento SEI.
   *
   * @return UnidadeDTO|null Unidade que realizou o envio, ou null quando o processo nao foi tramitado como
   *                         aberto, quando este nao e o orgao de origem ou quando a unidade nao pode ser
   *                         identificada.
   */
  public function obterUnidadeEnvioMultiplosOrgaos($numIdProcedimento)
  {
    try {
        $arrPrimeiroTramiteConcluido = $this->consultarPrimeiroTramiteConcluido($numIdProcedimento);
      if (is_null($arrPrimeiroTramiteConcluido) || is_null($arrPrimeiroTramiteConcluido['metadados'])) {
        return null;
      }

      if (!$this->verificarMultiplosOrgaosMetadados($arrPrimeiroTramiteConcluido['metadados'])) {
        return null;
      }

        $objTramiteDTO = $arrPrimeiroTramiteConcluido['tramite'];

        // So o orgao de origem registra o primeiro tramite como envio; no destino ele e de recebimento
      if ($objTramiteDTO->getStrStaTipoTramite() != ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO) {
        return null;
      }

        $numIdUnidadeEnvio = $objTramiteDTO->getNumIdUnidade();
      if (InfraString::isBolVazia($numIdUnidadeEnvio)) {
        return null;
      }

        $objUnidadeDTO = new UnidadeDTO();
        $objUnidadeDTO->setNumIdUnidade($numIdUnidadeEnvio);
        $objUnidadeDTO->retNumIdUnidade();
        $objUnidadeDTO->retStrSigla();
        $objUnidadeDTO->retStrDescricao();

        $objUnidadeRN = new UnidadeRN();

        return $objUnidadeRN->consultarRN0125($objUnidadeDTO);
    } catch (Exception $e) {
        LogSEI::getInstance()->gravar("Erro ao identificar a unidade de envio do processo $numIdProcedimento: " . $e->getMessage(), InfraLog::$ERRO);
    }

      return null;
  }

  /**
   * Indica se os metadados do tramite possuem a propriedade adicional multiplosOrgaos=true.
   *
   * @param object $objMetadados Os metadados do trâmite.
   * @return bool Retorna true se os metadados indicarem múltiplos órgãos, caso contrário false.
   */
  public function verificarMultiplosOrgaosMetadados($objMetadados)
  {
      $propriedadesAdicionais = (
          isset($objMetadados->propriedadesAdicionais) &&
          is_array($objMetadados->propriedadesAdicionais)
      )
          ? $objMetadados->propriedadesAdicionais
          : [];

    foreach ($propriedadesAdicionais as $valor) {
      if ($valor->chave === 'multiplosOrgaos' && $valor->valor === 'true') {
          return true;
      }
    }

      return false;
  }

  /**
   * Valida se o processo é de múltiplos órgãos, verificando a existência da propriedade adicional 'multiplosOrgaos' nos metadados do processo
   * @param int $numIdProcedimento
   * @return bool
   */
  public function validarProcessoBlocoMultiplosOrgaos($numIdProcedimento)
  {
      $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
      $objProcessoEletronicoDTO->setDblIdProcedimento($numIdProcedimento);
      $objTramiteBD = new TramiteBD(BancoSEI::getInstance());

      $objTramiteDTO = $objTramiteBD->consultarUltimoTramite($objProcessoEletronicoDTO);
    if ($objTramiteDTO === null) {
      return false;
    }

    try {
        $objProcessoEletronicoRN = new ProcessoEletronicoRN();
        $arrObjTramites = $objProcessoEletronicoRN->consultarTramites($objTramiteDTO->getNumIdTramite());
      if (empty($arrObjTramites)) {
          return false;
      }
        $objMetadados = $arrObjTramites[0];
    } catch (Exception $e) {
      LogSEI::getInstance()->gravar("Erro ao consultar trâmite para o processo $numIdProcedimento: " . $e->getMessage(), InfraLog::$ERRO);
      return false;
    }

      // Verificar se o processo é de múltiplos órgãos
      $propriedadesAdicionais = (
          isset($objMetadados->propriedadesAdicionais) &&
          is_array($objMetadados->propriedadesAdicionais)
      )
          ? $objMetadados->propriedadesAdicionais
          : [];
    if (in_array('multiplosOrgaos', array_column($propriedadesAdicionais, 'chave'))) {
      foreach ($propriedadesAdicionais as $valor) {
        if ($valor->chave === 'multiplosOrgaos' && $valor->valor === 'true') {
          return true;
          break;
        }
      }
    }
        
      return false;
  }

  /**
   * Valida se o processo pode ter o cancelamento recusado
   *
   * @param int $idProcedimento
   * @return void
   */
  public function validarProcessoRecusaCancelamento($idProcedimento, $motivoRecusa = '')
  {
    $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
    $objProcessoEletronicoDTO->setDblIdProcedimento($idProcedimento);

    $objTramiteBD = new TramiteBD(BancoSEI::getInstance());
    $objTramiteDTO = $objTramiteBD->consultarPrimeiroTramite($objProcessoEletronicoDTO, ProcessoEletronicoRN::$STA_TIPO_TRAMITE_RECEBIMENTO);
    if ($objTramiteDTO) {
      $arrTiProcessoEletronico = [
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS_CONCLUIR),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS_CONCLUIR),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_ENVIO_MULTIPLOS_ORGAOS),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_RECUSA),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_AUTO),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_ORIGEM),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_NAO_ASSINADO)
      ];

      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDblIdProtocolo($idProcedimento);
      $objAtividadeDTO->setNumIdTarefa($arrTiProcessoEletronico, InfraDTO::$OPER_IN);
      $objAtividadeDTO->setOrdDthAbertura(InfraDTO::$TIPO_ORDENACAO_DESC);
      $objAtividadeDTO->setNumMaxRegistrosRetorno(1);
      $objAtividadeDTO->retNumIdAtividade();
      $objAtividadeDTO->retNumIdTarefa();
      $objAtividadeDTO->retDblIdProcedimentoProtocolo();
      $objAtividadeDTO->retDthAbertura();
      $objAtividadeDTO->retDthConclusao();
    
      $objAtividadeRN = new AtividadeRN();
      $objAtividadeDTO = $objAtividadeRN->consultarRN0033($objAtividadeDTO);

      $objExpedirProcedimentoRN = new ExpedirProcedimentoRN();

      if ($objAtividadeDTO !== null && in_array($objAtividadeDTO->getNumIdTarefa(), [
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS),
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PEDIDO_SINC_MULTIPLOS_ORGAOS_CONCLUIR)
      ])) {
        $tramiteCanceladoRecusa = $this->consultarTramitesTodos(null, $objTramiteDTO->getStrNumeroRegistro());
        if (count($tramiteCanceladoRecusa) > 0) {
          $tramiteRecusa = $tramiteCanceladoRecusa[count($tramiteCanceladoRecusa) - 1]->situacaoAtual;
          $arrayRecusa = [
            ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO,
            ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECUSADO,
            ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO_AUTOMATICAMENTE,
            ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CIENCIA_RECUSA
          ];
          if (in_array($tramiteRecusa, $arrayRecusa)) {
            switch ($tramiteRecusa) {
              case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO:
                $idTarefaRecusa = ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO;
                  break;
              case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECUSADO:
              case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CIENCIA_RECUSA:
                $idTarefaRecusa = ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_RECUSA;
                  break;
              case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO_AUTOMATICAMENTE:
                $idTarefaRecusa = ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_AUTO;
                  break;
            }
            
            $objProcedimentoDTO = $objExpedirProcedimentoRN->consultarProcedimento($idProcedimento);
            $this->gravarAtividadeMultiplosOrgaos($objProcedimentoDTO, $objTramiteDTO->getNumIdTramite(), $idTarefaRecusa, null, $motivoRecusa);
          }
        }
      }
    }
  }

  public function gravarAtividadeMultiplosOrgaos(ProcedimentoDTO $objProcedimentoDTO, $numIdTramite, $penTarefa, $numIdUnidade = null, $motivoRecusa = '')
  {
    $objTarefaDTO = new TarefaDTO();
    $objTarefaDTO->retNumIdTarefa();
    $objTarefaDTO->retStrSinLancarAndamentoFechado();
    $objTarefaDTO->setStrIdTarefaModulo($penTarefa);

    $objTarefaRN = new TarefaRN();
    $objTarefaDTO = $objTarefaRN->consultar($objTarefaDTO);

    if($objTarefaDTO === null) {
      return false;
    }

    $idTarefa = $objTarefaDTO->getNumIdTarefa();
    $strDataHoraAtual = InfraData::getStrDataHoraAtual();
    $objAtividadeDTO = new AtividadeDTO();
    $objAtividadeDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
    $objAtividadeDTO->setNumIdUnidade($numIdUnidade ?? SessaoSEI::getInstance()->getNumIdUnidadeAtual());
    $objAtividadeDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
    $objAtividadeDTO->setNumIdUnidadeOrigem(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
    $objAtividadeDTO->setNumIdUsuarioOrigem(SessaoSEI::getInstance()->getNumIdUsuario());
    $objAtividadeDTO->setNumIdUsuarioAtribuicao(SessaoSEI::getInstance()->getNumIdUsuario());
    $objAtividadeDTO->setNumIdTarefa($idTarefa);
    $objAtividadeDTO->setStrSinInicial('N');
    $objAtividadeDTO->setDtaPrazo(null);
    $objAtividadeDTO->setNumIdUsuarioAtribuicao(null);
    $objAtividadeDTO->setNumIdUsuarioVisualizacao(null);
    $objAtividadeDTO->setDthAbertura($strDataHoraAtual);
    $objAtividadeDTO->setNumTipoVisualizacao(AtividadeRN::$TV_VISUALIZADO);

    if ($objTarefaDTO->getStrSinLancarAndamentoFechado() == 'S') {
      //lança andamento fechado
      $objAtividadeDTO->setNumIdUsuarioConclusao(SessaoSEI::getInstance()->getNumIdUsuario());
      $objAtividadeDTO->setDthConclusao($strDataHoraAtual);
    } else {
      $objAtividadeDTO->setNumIdUsuarioConclusao(null);
      $objAtividadeDTO->setDthConclusao(null);
    }

    $objAtividadeBD = new AtividadeBD($this->getObjInfraIBanco());
    $objAtividadeDTO = $objAtividadeBD->cadastrar($objAtividadeDTO);

    $objAtributoAndamentoRN = new AtributoAndamentoRN();

    $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
    $objAtributoAndamentoDTO->setStrNome('PROTOCOLO_FORMATADO');
    $objAtributoAndamentoDTO->setStrValor($objProcedimentoDTO->getStrProtocoloProcedimentoFormatado());
    $objAtributoAndamentoDTO->setStrIdOrigem($objProcedimentoDTO->getDblIdProcedimento());
    $objAtributoAndamentoDTO->setNumIdAtividade($objAtividadeDTO->getNumIdAtividade());
    $objAtributoAndamentoRN->cadastrarRN1363($objAtributoAndamentoDTO);

    if (!empty($motivoRecusa)) {
      $eRecusaSincronizacao = $penTarefa == ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_RECUSA;
      $temObsRecusa = strpos($motivoRecusa, '. OBS: A recusa é uma das três formas de conclusão de trâmite. Portanto, não é um erro.') !== false;
      if ($eRecusaSincronizacao && $temObsRecusa) {
        $motivoRecusa = str_replace('. OBS: A recusa é uma das três formas de conclusão de trâmite. Portanto, não é um erro.', '', $motivoRecusa);
      }
      $atributoNome = $penTarefa == ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_CANCELADO_ORIGEM
          ? 'MOTIVO_CANCELAMENTO' : 'MOTIVO_RECUSA';
      $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
      $objAtributoAndamentoDTO->setStrNome($atributoNome);
      $objAtributoAndamentoDTO->setStrValor($motivoRecusa);
      $objAtributoAndamentoDTO->setStrIdOrigem($objProcedimentoDTO->getDblIdProcedimento());
      $objAtributoAndamentoDTO->setNumIdAtividade($objAtividadeDTO->getNumIdAtividade());
      $objAtributoAndamentoRN->cadastrarRN1363($objAtributoAndamentoDTO);
    }

    $arrObjTramite = $this->consultarTramites($numIdTramite);

    $objTramite = array_pop($arrObjTramite);

    $objEstrutura = $this->consultarEstrutura(
        $objTramite->destinatario->identificacaoDoRepositorioDeEstruturas,
        $objTramite->destinatario->numeroDeIdentificacaoDaEstrutura,
        true
    );

    $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
    $objAtributoAndamentoDTO->setStrNome('UNIDADE');
    $objAtributoAndamentoDTO->setStrValor($objEstrutura->nome);
    $objAtributoAndamentoDTO->setStrIdOrigem($objEstrutura->numeroDeIdentificacaoDaEstrutura);
    $objAtributoAndamentoDTO->setNumIdAtividade($objAtividadeDTO->getNumIdAtividade());
    $objAtributoAndamentoRN->cadastrarRN1363($objAtributoAndamentoDTO);

    $objRepositorioDTO = $this->consultarRepositoriosDeEstruturas($objTramite->destinatario->identificacaoDoRepositorioDeEstruturas);

    if (!empty($objRepositorioDTO)) {
      $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
      $objAtributoAndamentoDTO->setStrNome('REPOSITORIO');
      $objAtributoAndamentoDTO->setStrValor($objRepositorioDTO->getStrNome());
      $objAtributoAndamentoDTO->setStrIdOrigem($objRepositorioDTO->getNumId());
      $objAtributoAndamentoDTO->setNumIdAtividade($objAtividadeDTO->getNumIdAtividade());
      $objAtributoAndamentoRN->cadastrarRN1363($objAtributoAndamentoDTO);
    }
      
  }

  /**
   * Verifica se o processo possui documento interno não assinado, ou seja, documento com status de editor interno e que não esteja cancelado, e que não possua assinatura cadastrada
   *
   * @param int $dblIdProcedimento
   * @return bool
   */
  public function possuiDocumentoInternoNaoAssinado($dblIdProcedimento)
  {
    $objDocumentoDTO = new DocumentoDTO();
    $objDocumentoDTO->setDblIdProcedimento($dblIdProcedimento);
    $objDocumentoDTO->retDblIdDocumento();
    $objDocumentoDTO->retStrStaDocumento();
    $objDocumentoDTO->retStrStaEstadoProtocolo();

    $objDocumentoRN = new DocumentoRN();
    $arrObjDocumentoDTO = (array)$objDocumentoRN->listarRN0008($objDocumentoDTO);

    if (empty($arrObjDocumentoDTO)) {
      return false;
    }

    $objAssinaturaDTO = new AssinaturaDTO();
    $objAssinaturaDTO->setDistinct(true);
    $objAssinaturaDTO->retDblIdDocumento();

    $objAssinaturaRN = new AssinaturaRN();
    foreach ($arrObjDocumentoDTO as $objDocumentoDTO) {
      if ($objDocumentoDTO->getStrStaDocumento() != DocumentoRN::$TD_EDITOR_INTERNO) {
        continue;
      }

      if ($objDocumentoDTO->getStrStaEstadoProtocolo() == ProtocoloRN::$TE_DOCUMENTO_CANCELADO) {
        continue;
      }

      $objAssinaturaDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
      if ($objAssinaturaRN->contarRN1324($objAssinaturaDTO) == 0) {
        return true;
      }
    }

    return false;
  }

  public function cadastrarAtividadePedidoSincronizacao(ProcedimentoDTO $objProcedimentoDTO, string $tarefa, $numIdUnidade = null)
    {
    try {
        // Unidade explicita evita gravar o andamento na unidade remanescente da sessao
        // do worker (simularLogin de jobs anteriores de outros processos).
      if (empty($numIdUnidade)) {
        $numIdUnidade = SessaoSEI::getInstance()->getNumIdUnidadeAtual();
      }

        $idTarefa = ProcessoEletronicoRN::obterIdTarefaModulo($tarefa);

        $objTarefaDTO = new TarefaDTO();
        $objTarefaDTO->retNumIdTarefa();
        $objTarefaDTO->retStrSinLancarAndamentoFechado();
        $objTarefaDTO->setNumIdTarefa($idTarefa);

        $objTarefaRN = new TarefaRN();
        $objTarefaDTO = $objTarefaRN->consultar($objTarefaDTO);

      if($objTarefaDTO === null) {
        return false;
      }

        $idTarefa = $objTarefaDTO->getNumIdTarefa();
        $strDataHoraAtual = InfraData::getStrDataHoraAtual();
        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
        $objAtividadeDTO->setNumIdUnidade($numIdUnidade);
        $objAtividadeDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
        $objAtividadeDTO->setNumIdUnidadeOrigem($numIdUnidade);
        $objAtividadeDTO->setNumIdUsuarioOrigem(SessaoSEI::getInstance()->getNumIdUsuario());
        $objAtividadeDTO->setNumIdUsuarioAtribuicao(SessaoSEI::getInstance()->getNumIdUsuario());
        $objAtividadeDTO->setNumIdTarefa($idTarefa);
        $objAtividadeDTO->setStrSinInicial('N');
        $objAtividadeDTO->setDtaPrazo(null);
        $objAtividadeDTO->setNumIdUsuarioAtribuicao(null);
        $objAtividadeDTO->setNumIdUsuarioVisualizacao(null);
        $objAtividadeDTO->setDthAbertura($strDataHoraAtual);
        $objAtividadeDTO->setNumTipoVisualizacao(AtividadeRN::$TV_VISUALIZADO);

      if ($objTarefaDTO->getStrSinLancarAndamentoFechado() == 'S') {
        //lança andamento fechado
        $objAtividadeDTO->setNumIdUsuarioConclusao(SessaoSEI::getInstance()->getNumIdUsuario());
        $objAtividadeDTO->setDthConclusao($strDataHoraAtual);
      } else {
        $objAtividadeDTO->setNumIdUsuarioConclusao(null);
        $objAtividadeDTO->setDthConclusao(null);
      }

        $objAtividadeBD = new AtividadeBD($this->getObjInfraIBanco());
        $objAtividadeDTO = $objAtividadeBD->cadastrar($objAtividadeDTO);

        $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
        $objAtributoAndamentoDTO->setStrNome('PROTOCOLO_FORMATADO');
        $objAtributoAndamentoDTO->setStrValor($objProcedimentoDTO->getStrProtocoloProcedimentoFormatado());
        $objAtributoAndamentoDTO->setStrIdOrigem($objProcedimentoDTO->getDblIdProcedimento());
        $objAtributoAndamentoDTO->setNumIdAtividade($objAtividadeDTO->getNumIdAtividade());
        $objAtributoAndamentoDTO->setNumIdAtividade($objAtividadeDTO->getNumIdAtividade());
        $objAtributoAndamentoRN = new AtributoAndamentoRN();
        $objAtributoAndamentoRN->cadastrarRN1363($objAtributoAndamentoDTO);
    } catch (\Exception $e) {
        $this->gravarLogDebug("Erro ao gravar atividade múltiplos órgãos: $e", 0, true);
    }
  }
  
  public function tratarCodigoErro($idRepositorioEstrutura, $stringJson, $mensagem)
    {
    try {
      // Agora volta para UTF-8
      $messageUtf8 = mb_convert_encoding($stringJson, 'UTF-8', 'ISO-8859-1');
      // Decodifica para array
      $json = json_decode($messageUtf8, true);
      if (isset($json['codigoErro']) && isset($json['message'])) {
        switch ($json['codigoErro']) {
          case '0055':
            $objRepositorioDTO = $this->consultarRepositoriosDeEstruturas($idRepositorioEstrutura);
            $nome = $objRepositorioDTO->getStrNome();
            $mensagem = "A unidade pesquisada não está vinculada à estrutura organizacional selecionada: "
              . $nome . ". Por favor, verifique se a unidade pertence a outra estrutura.";
              break;
        }

      }
    } catch (Exception $e) {
      // Não faz nada, pois a mensagem já está definida
    }

      return $mensagem;
  }
  
  public function get($endpoint, $params = [])
    {
      return $this->getArrPenWsRest('GET', $endpoint, ['query' => $params]);
  }
  
  public function post($endpoint, $data = [])
    {
      return $this->getArrPenWsRest('POST', $endpoint, ['json' => $data]);
  }
  
  public function put($endpoint, $data = [])
    {
      return $this->getArrPenWsRest('PUT', $endpoint, ['json' => $data]);
  }
  
  public function delete($endpoint, $params = [])
    {
      return $this->getArrPenWsRest('DELETE', $endpoint, ['query' => $params]);
  }

  private function getStackParaLog(): HandlerStack {
      // Monolog
      $logger = new Logger('mod_sei_pen_logger');
      $logger->pushHandler(new StreamHandler('php://stdout'));
      // Handler base
      $handler = new CurlHandler();

      // Decorator
      $logPenHandler = new LogPenHandler($handler, $logger);

      // Stack
      $stack = HandlerStack::create($logPenHandler);
      return $stack;
  }

  /**
   * Retorna o dado da assinatura (nome ou cargo/tratamento) recebido do barramento. Quando o dado não
   * está preenchido, utiliza o texto padrão "Informação inexistente" ao invés de recusar o trâmite,
   * mantendo o mesmo tratamento tolerante adotado na expedição. Issue #1178.
   * 
   * @param string|null $strValor Valor recebido do barramento
   * @return string Valor recebido do barramento ou texto padrão quando não preenchido
   */
  public function obterDadoAssinaturaOuPadrao($strValor)
    {
    if (InfraString::isBolVazia($strValor)) {
          //Texto padrão da fonte (ISO-8859-1) convertido para UTF-8, mantendo o padrão dos dados recebidos do barramento.
          return mb_convert_encoding('Informação inexistente', 'UTF-8', 'ISO-8859-1');
    }

      return mb_convert_encoding($strValor, 'UTF-8', 'ISO-8859-1');
  }
}
