<?php
declare(strict_types=1);

// AIのAPIが決まるまでの仮の問題。answer は正解の choices の番号（0始まり）。
return [
    ['question' => 'VPCピアリングでできることは？', 'choices' => ['2つのVPCをプライベートIPで通信させる', 'VPCをインターネットに公開する', 'VPC内のデータを自動でバックアップする'], 'answer' => 0, 'explanation' => 'VPC同士を接続し、プライベートIPアドレスで通信できるようにします。'],
    ['question' => 'AとB、BとCがピアリングされているとき、AとCは通信できる？', 'choices' => ['自動でできる', 'Bを経由した通信はできない', '同じリージョンならできる'], 'answer' => 1, 'explanation' => '推移的なピアリングはサポートされません。AとCを直接つなぐ必要があります。'],
    ['question' => 'CIDRが重複するVPC同士のピアリングは？', 'choices' => ['作成できる', '同じアカウントなら作成できる', '作成できない'], 'answer' => 2, 'explanation' => 'IPアドレス範囲が重なると宛先を区別できないため、作成できません。'],
    ['question' => 'ピアリングを承認した後、通信するために必要な設定は？', 'choices' => ['ルートテーブルにルートを追加する', 'NATゲートウェイを作る', 'Elastic IPを割り当てる'], 'answer' => 0, 'explanation' => '相手のCIDR宛てのルートを追加します。セキュリティグループ等の許可も必要です。'],
    ['question' => 'サブネットを「パブリックサブネット」にするものは？', 'choices' => ['名前にpublicと付ける', 'インターネットゲートウェイへのルート', 'サイズを大きくする'], 'answer' => 1, 'explanation' => 'ルートテーブルにインターネットゲートウェイ宛てのルートがあるサブネットです。'],
    ['question' => 'プライベートサブネットからインターネットへ出る通信（IPv4）に使うのは？', 'choices' => ['VPCピアリング', 'ネットワークACL', 'NATゲートウェイ'], 'answer' => 2, 'explanation' => 'NATゲートウェイを使うと、外からの接続開始を受けずに外へ通信できます。'],
    ['question' => 'セキュリティグループの特徴は？', 'choices' => ['ステートフル', 'ステートレス', '拒否ルールだけを書ける'], 'answer' => 0, 'explanation' => '許可した通信の戻りは自動で許可されます。書けるのは許可ルールだけです。'],
    ['question' => 'ネットワークACLが適用される単位は？', 'choices' => ['インスタンス', 'サブネット', 'リージョン'], 'answer' => 1, 'explanation' => 'ネットワークACLはサブネット単位で、ステートレスです。'],
    ['question' => '1つのサブネットがまたがれるアベイラビリティゾーンの数は？', 'choices' => ['3つまで', '制限なし', '1つだけ'], 'answer' => 2, 'explanation' => 'サブネットは1つのアベイラビリティゾーン内に作られます。'],
    ['question' => 'ゲートウェイ型VPCエンドポイントが対応するサービスは？', 'choices' => ['S3とDynamoDB', 'EC2とRDS', 'LambdaとSQS'], 'answer' => 0, 'explanation' => 'ゲートウェイ型はS3とDynamoDB向けです。'],
    ['question' => '多数のVPCをハブのようにまとめて接続するサービスは？', 'choices' => ['インターネットゲートウェイ', 'Transit Gateway', 'Route 53'], 'answer' => 1, 'explanation' => 'Transit Gatewayを中心にすると、VPC同士を1対1で何本もつなぐ必要がありません。'],
    ['question' => '異なるリージョンのVPC同士はピアリングできる？', 'choices' => ['できない', '同じCIDRならできる', 'できる'], 'answer' => 2, 'explanation' => 'リージョン間VPCピアリングが使えます。CIDRは重複できません。'],
];
