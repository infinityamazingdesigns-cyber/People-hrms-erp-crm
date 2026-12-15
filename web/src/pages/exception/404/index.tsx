import { Link } from '@umijs/max';
import { Button, Card, Result } from 'antd';
import React from 'react';

const Exception404: React.FC = () => {
  return (
    <Card variant="borderless">
      <Result
        status="404"
        title="404"
        subTitle={'This page does not exist.'}
        extra={
          <Link to="/">
            <Button type="primary">
              Back home
            </Button>
          </Link>
        }
      />
    </Card>
  );
};

export default Exception404;
